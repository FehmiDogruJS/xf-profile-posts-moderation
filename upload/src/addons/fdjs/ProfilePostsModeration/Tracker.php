<?php

namespace fdjs\ProfilePostsModeration;

use XF\Entity\User;
use XF\Mvc\Entity\Entity;

/**
 * Captures profile post / comment deletions and edits.
 *
 * Design notes:
 *  - Only a single INSERT is written at event time (no entity layer).
 *  - Edits additionally upsert a single counter row.
 *  - Moderators and administrators are not tracked.
 */
class Tracker
{
	const TABLE_LOG = 'xf_fdjs_ppm_log';
	const TABLE_COUNT = 'xf_fdjs_ppm_edit_count';

	/** @var array Per-request cache: "type-id" => edit_count */
	protected static $editCounts = [];

	public static function isMonitored(User $user = null)
	{
		$user = $user ?: \XF::visitor();
		if (!$user || !$user->user_id)
		{
			return false;
		}

		return !($user->is_admin || $user->is_moderator);
	}

	/**
	 * Per-group permission: -1 = unlimited, 0 = no edits, n = n edits.
	 */
	public static function getEditLimit(User $user = null)
	{
		$user = $user ?: \XF::visitor();
		return (int) $user->hasPermission('profilePost', 'fdjsPpmEditLimit');
	}

	/**
	 * @return \XF\Phrase|null Error message if the edit must be blocked
	 */
	protected static function getEditBlockError($contentType, $contentId)
	{
		$limit = self::getEditLimit();
		if ($limit < 0)
		{
			return null;
		}

		if ($limit == 0)
		{
			return \XF::phrase('fdjs_ppm_edit_not_allowed');
		}

		if (self::getEditCount($contentType, $contentId) >= $limit)
		{
			return \XF::phrase('fdjs_ppm_edit_limit_reached');
		}

		return null;
	}

	/**
	 * Used by the UI (Edit link) and the controller permission check.
	 * Only hits the database when a tracked user edits their own content.
	 */
	public static function canEditMore($contentType, $contentId, $ownerUserId, &$error = null)
	{
		$visitor = \XF::visitor();
		if (!self::isMonitored($visitor) || $visitor->user_id != $ownerUserId)
		{
			return true;
		}

		$blockError = self::getEditBlockError($contentType, $contentId);
		if ($blockError)
		{
			$error = $blockError;
			return false;
		}

		return true;
	}

	/**
	 * Called from Entity::_preSave. This is the server-side edit lock.
	 *
	 * @return array|null Edit data to be logged
	 */
	public static function beforeSave(Entity $entity, $contentType, $contentId, $ownerUserId)
	{
		if (!$entity->isUpdate() || !$entity->isChanged('message'))
		{
			return null;
		}

		$visitor = \XF::visitor();
		if (!self::isMonitored($visitor))
		{
			return null;
		}

		if ($visitor->user_id == $ownerUserId)
		{
			$blockError = self::getEditBlockError($contentType, $contentId);
			if ($blockError)
			{
				$entity->error($blockError, 'message');
				return null;
			}
		}

		return [
			'old' => (string) $entity->getExistingValue('message'),
			'new' => (string) $entity->get('message')
		];
	}

	/**
	 * Called from Entity::_postSave.
	 *
	 * @param Entity $entity  ProfilePost / ProfilePostComment providing fdjsPpmLogData()
	 */
	public static function afterSave(Entity $entity, array $pendingEdit = null)
	{
		if ($pendingEdit)
		{
			$data = $entity->fdjsPpmLogData();
			$editNumber = self::incrementEditCount($data['content_type'], $data['content_id']);
			self::writeLog('edit', $data, $pendingEdit['old'], $pendingEdit['new'], $editNumber);
		}

		if ($entity->isUpdate()
			&& $entity->isStateChanged('message_state', 'deleted') == 'enter'
			&& self::isMonitored()
		)
		{
			self::writeLog('delete', $entity->fdjsPpmLogData(), (string) $entity->get('message'), null, 0, self::getDeleteReason($entity));
		}

		// If a moderator restored the content through XenForo's own "undelete",
		// close the pending deletion entries for this content.
		if ($entity->isUpdate()
			&& $entity->isStateChanged('message_state', 'deleted') == 'leave'
		)
		{
			$visitor = \XF::visitor();
			if ($visitor->user_id && !self::isMonitored($visitor))
			{
				$data = $entity->fdjsPpmLogData();
				$db = \XF::db();

				$ids = $db->fetchAllColumn(
					'SELECT log_id FROM ' . self::TABLE_LOG . '
						WHERE content_type = ? AND content_id = ? AND action = ? AND is_reviewed = 0
						LIMIT 200',
					[$data['content_type'], $data['content_id'], 'delete']
				);

				if ($ids)
				{
					/** @var \fdjs\ProfilePostsModeration\Repository\Log $repo */
					$repo = \XF::repository('fdjs\ProfilePostsModeration:Log');
					$repo->markReviewedByIds($ids, 'restored', $visitor);
				}
			}
		}
	}

	/**
	 * Called from Entity::_postDelete (hard delete).
	 */
	public static function afterDelete(Entity $entity)
	{
		// If it was soft-deleted first, the entry was already written then.
		if ($entity->getExistingValue('message_state') == 'deleted')
		{
			return;
		}

		if (!self::isMonitored())
		{
			return;
		}

		self::writeLog('delete', $entity->fdjsPpmLogData(), (string) $entity->get('message'));
	}

	/**
	 * XenForo writes the reason to the DeletionLog relation in softDelete();
	 * the relation is already populated by _postSave.
	 */
	protected static function getDeleteReason(Entity $entity)
	{
		try
		{
			$deletionLog = $entity->getRelation('DeletionLog');
			return $deletionLog ? (string) $deletionLog->delete_reason : '';
		}
		catch (\Throwable $e)
		{
			return '';
		}
	}

	public static function getEditCount($contentType, $contentId)
	{
		$key = $contentType . '-' . $contentId;
		if (!array_key_exists($key, self::$editCounts))
		{
			self::$editCounts[$key] = (int) \XF::db()->fetchOne(
				'SELECT edit_count FROM ' . self::TABLE_COUNT . ' WHERE content_type = ? AND content_id = ?',
				[$contentType, $contentId]
			);
		}

		return self::$editCounts[$key];
	}

	protected static function incrementEditCount($contentType, $contentId)
	{
		$current = self::getEditCount($contentType, $contentId);

		\XF::db()->query(
			'INSERT INTO ' . self::TABLE_COUNT . ' (content_type, content_id, edit_count)
				VALUES (?, ?, 1)
				ON DUPLICATE KEY UPDATE edit_count = LEAST(edit_count + 1, 65535)',
			[$contentType, $contentId]
		);

		$new = min($current + 1, 65535);
		self::$editCounts[$contentType . '-' . $contentId] = $new;

		return $new;
	}

	protected static function writeLog($action, array $data, $oldMessage, $newMessage = null, $editNumber = 0, $deleteReason = '')
	{
		$visitor = \XF::visitor();

		$flags = [];
		try
		{
			$flags = Detector::scan([$oldMessage, (string) $newMessage]);
		}
		catch (\Throwable $e)
		{
			// A detection error must never block the log entry.
			\XF::logException($e, false, '[fdjs/ProfilePostsModeration] ');
		}

		\XF::db()->insert(self::TABLE_LOG, [
			'action' => $action,
			'content_type' => $data['content_type'],
			'content_id' => $data['content_id'],
			'profile_post_id' => $data['profile_post_id'],
			'profile_user_id' => $data['profile_user_id'],
			'content_user_id' => $data['user_id'],
			'content_username' => utf8_substr((string) $data['username'], 0, 50),
			'actor_user_id' => $visitor->user_id,
			'actor_username' => utf8_substr((string) $visitor->username, 0, 50),
			'content_date' => $data['content_date'],
			'old_message' => $oldMessage,
			'new_message' => $newMessage,
			'edit_number' => $editNumber,
			'log_date' => \XF::$time,
			'ip_address' => \XF::options()->fdjsPpmLogIp ? self::getIpBinary() : '',
			'flags' => implode(',', $flags),
			'is_suspicious' => $flags ? 1 : 0,
			'delete_reason' => utf8_substr(trim((string) $deleteReason), 0, 100)
		]);
	}

	protected static function getIpBinary()
	{
		try
		{
			$ip = \XF::app()->request()->getIp();
			if ($ip)
			{
				$binary = \XF\Util\Ip::convertIpStringToBinary($ip);
				return $binary ?: '';
			}
		}
		catch (\Throwable $e)
		{
		}

		return '';
	}
}
