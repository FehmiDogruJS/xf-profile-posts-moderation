<?php

namespace fdjs\ProfilePostsModeration\Repository;

use fdjs\ProfilePostsModeration\Entity\Log as LogEntity;
use fdjs\ProfilePostsModeration\Listener;
use XF\Entity\User;
use XF\Mvc\Entity\Finder;
use XF\Mvc\Entity\Repository;

class Log extends Repository
{
	const TABLE = 'xf_fdjs_ppm_log';
	const TABLE_ACTION = 'xf_fdjs_ppm_action';

	// ------------------------------------------------------------ listeleme

	/**
	 * Keyset pagination. No OFFSET, so it stays fast as the table grows.
	 *
	 * @param array $conditions content_user_id, profile_user_id, review_user_id,
	 *                          status, content_type, suspicious, min_log_id, max_log_id
	 *
	 * @return array ['items' => LogEntity[], 'newerId' => int, 'olderId' => int]
	 */
	public function fetchLogPage($action, $reviewed, array $conditions, $before, $after, $perPage)
	{
		$makeFinder = function () use ($action, $reviewed, $conditions)
		{
			$finder = $this->finder('fdjs\ProfilePostsModeration:Log')
				->where('action', $action)
				->where('is_reviewed', $reviewed ? 1 : 0);

			$this->applyLogConditions($finder, $conditions);

			return $finder;
		};

		$page = $this->keysetFetch($makeFinder, 'log_id', $before, $after, $perPage, ['User', 'Actor', 'ProfileUser', 'Reviewer']);

		if ($page['items'])
		{
			$this->hydrateContents($page['items']);
		}

		return $page;
	}

	protected function applyLogConditions(Finder $finder, array $conditions)
	{
		if (!empty($conditions['content_user_id']))
		{
			$finder->where('content_user_id', (int) $conditions['content_user_id']);
		}
		if (!empty($conditions['profile_user_id']))
		{
			$finder->where('profile_user_id', (int) $conditions['profile_user_id']);
		}
		if (!empty($conditions['review_user_id']))
		{
			$finder->where('review_user_id', (int) $conditions['review_user_id']);
		}
		if (!empty($conditions['status']))
		{
			$finder->where('status', $conditions['status']);
		}
		if (!empty($conditions['content_type']))
		{
			$finder->where('content_type', $conditions['content_type']);
		}
		if (!empty($conditions['suspicious']))
		{
			$finder->where('is_suspicious', 1);
		}
		if (!empty($conditions['min_log_id']))
		{
			$finder->where('log_id', '>=', (int) $conditions['min_log_id']);
		}
		if (!empty($conditions['max_log_id']))
		{
			$finder->where('log_id', '<=', (int) $conditions['max_log_id']);
		}
	}

	/**
	 * @return array ['items' => [...], 'newerId' => int, 'olderId' => int]
	 */
	protected function keysetFetch(callable $makeFinder, $idColumn, $before, $after, $perPage, array $with = [])
	{
		/** @var Finder $finder */
		$finder = $makeFinder();
		if ($with)
		{
			$finder->with($with);
		}

		if ($after)
		{
			$finder->where($idColumn, '>', $after)->order($idColumn, 'ASC');
		}
		else
		{
			if ($before)
			{
				$finder->where($idColumn, '<', $before);
			}
			$finder->order($idColumn, 'DESC');
		}

		$items = $finder->limit($perPage + 1)->fetch()->toArray();
		$hasMore = count($items) > $perPage;
		$items = array_slice($items, 0, $perPage, true);

		if ($after)
		{
			$items = array_reverse($items, true);
		}

		if (!$items)
		{
			return ['items' => [], 'newerId' => 0, 'olderId' => 0];
		}

		$ids = array_keys($items);
		$firstId = max($ids);
		$lastId = min($ids);

		$exists = function ($operator, $id) use ($makeFinder, $idColumn)
		{
			/** @var Finder $f */
			$f = $makeFinder();
			return (bool) $f->where($idColumn, $operator, $id)->order($idColumn, $operator === '<' ? 'DESC' : 'ASC')->fetchOne();
		};

		if ($after)
		{
			$hasNewer = $hasMore;
			$hasOlder = $exists('<', $lastId);
		}
		else
		{
			$hasOlder = $hasMore;
			$hasNewer = $before ? $exists('>', $firstId) : false;
		}

		return [
			'items' => $items,
			'newerId' => $hasNewer ? $firstId : 0,
			'olderId' => $hasOlder ? $lastId : 0
		];
	}

	/**
	 * Converts a date range into a log_id range (log_id grows with time).
	 *
	 * @return array|false [min, max], or false if there are no entries in the range
	 */
	public function getLogIdBoundsForDates($from, $toExclusive)
	{
		$db = $this->db();
		$min = 0;
		$max = 0;

		if ($from)
		{
			$min = (int) $db->fetchOne(
				'SELECT log_id FROM ' . self::TABLE . ' WHERE log_date >= ? ORDER BY log_date ASC, log_id ASC LIMIT 1',
				$from
			);
			if (!$min)
			{
				return false;
			}
		}

		if ($toExclusive)
		{
			$max = (int) $db->fetchOne(
				'SELECT log_id FROM ' . self::TABLE . ' WHERE log_date < ? ORDER BY log_date DESC, log_id DESC LIMIT 1',
				$toExclusive
			);
			if (!$max || ($min && $max < $min))
			{
				return false;
			}
		}

		return [$min, $max];
	}

	public function countPending($action)
	{
		return (int) $this->db()->fetchOne(
			'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE action = ? AND is_reviewed = 0',
			$action
		);
	}

	/**
	 * Loads the content for a page with one query per content type.
	 *
	 * @param LogEntity[] $logs
	 */
	public function hydrateContents(array $logs)
	{
		$byType = [];
		foreach ($logs AS $log)
		{
			$byType[$log->content_type][$log->content_id] = $log->content_id;
		}

		$contents = [];
		foreach ($byType AS $type => $ids)
		{
			$shortName = $type === 'profile_post_comment' ? 'XF:ProfilePostComment' : 'XF:ProfilePost';
			$contents[$type] = $this->em->findByIds($shortName, array_values($ids));
		}

		foreach ($logs AS $log)
		{
			$collection = isset($contents[$log->content_type]) ? $contents[$log->content_type] : null;
			$log->setContent($collection && isset($collection[$log->content_id]) ? $collection[$log->content_id] : null);
		}
	}

	public function findHistory(LogEntity $log, $limit = 100)
	{
		return $this->finder('fdjs\ProfilePostsModeration:Log')
			->where('content_type', $log->content_type)
			->where('content_id', $log->content_id)
			->with(['User', 'Actor', 'Reviewer'])
			->order('log_id', 'ASC')
			->limit($limit);
	}

	// --------------------------------------------------------- actions / notes

	/**
	 * Fetches actions and notes for the given entries in one query.
	 *
	 * @return array log_id => Action[] (eskiden yeniye)
	 */
	public function getActionsForLogs(array $logIds, $notesOnly = false)
	{
		$logIds = array_values(array_unique(array_map('intval', $logIds)));
		if (!$logIds)
		{
			return [];
		}

		$finder = $this->finder('fdjs\ProfilePostsModeration:Action')
			->where('log_id', $logIds)
			->with('User')
			->order('action_id', 'ASC')
			->limit(1000);

		if ($notesOnly)
		{
			$finder->where('action', 'note');
		}

		$grouped = [];
		foreach ($finder->fetch() AS $action)
		{
			$grouped[$action->log_id][$action->action_id] = $action;
		}

		return $grouped;
	}

	public function fetchActionPage(array $conditions, $before, $after, $perPage)
	{
		$makeFinder = function () use ($conditions)
		{
			$finder = $this->finder('fdjs\ProfilePostsModeration:Action');
			if (!empty($conditions['user_id']))
			{
				$finder->where('user_id', (int) $conditions['user_id']);
			}
			if (!empty($conditions['action']))
			{
				$finder->where('action', $conditions['action']);
			}
			return $finder;
		};

		return $this->keysetFetch($makeFinder, 'action_id', $before, $after, $perPage, ['User', 'Log', 'Log.User']);
	}

	public function addAction($logId, $action, $userId, $username, $note = '')
	{
		$this->db()->insert(self::TABLE_ACTION, [
			'log_id' => (int) $logId,
			'user_id' => (int) $userId,
			'username' => utf8_substr((string) $username, 0, 50),
			'action' => $action,
			'note' => (string) $note,
			'action_date' => \XF::$time
		]);
	}

	protected function addActionsBulk(array $logIds, $action, $userId, $username)
	{
		$rows = [];
		foreach ($logIds AS $logId)
		{
			$rows[] = [
				'log_id' => (int) $logId,
				'user_id' => (int) $userId,
				'username' => utf8_substr((string) $username, 0, 50),
				'action' => $action,
				'note' => '',
				'action_date' => \XF::$time
			];
		}

		if ($rows)
		{
			$this->db()->insertBulk(self::TABLE_ACTION, $rows);
		}
	}

	public function addNote(LogEntity $log, User $user, $note)
	{
		$this->addAction($log->log_id, 'note', $user->user_id, $user->username, $note);
	}

	protected static function statusToAction($status)
	{
		switch ($status)
		{
			case 'approved': return 'approve';
			case 'warned': return 'warn';
			default: return 'restore';
		}
	}

	public function markReviewed(LogEntity $log, $status, User $reviewer = null, $warningId = 0)
	{
		$reviewer = $reviewer ?: \XF::visitor();

		$log->status = $status;
		$log->is_reviewed = true;
		$log->review_user_id = $reviewer->user_id;
		$log->review_date = \XF::$time;
		if ($warningId)
		{
			$log->warning_id = $warningId;
		}
		$log->save();

		$this->addAction($log->log_id, self::statusToAction($status), $reviewer->user_id, $reviewer->username);
		Listener::clearPendingCache();
	}

	/**
	 * Bulk status change plus one action row per entry.
	 */
	public function markReviewedByIds(array $logIds, $status, User $reviewer, $onlyPending = true, $warningId = 0)
	{
		$logIds = array_values(array_unique(array_filter(array_map('intval', $logIds))));
		if (!$logIds)
		{
			return 0;
		}

		$db = $this->db();

		if ($onlyPending)
		{
			$logIds = $db->fetchAllColumn(
				'SELECT log_id FROM ' . self::TABLE . ' WHERE log_id IN (' . $db->quote($logIds) . ') AND is_reviewed = 0'
			);
			if (!$logIds)
			{
				return 0;
			}
		}

		$set = [
			'status' => $status,
			'is_reviewed' => 1,
			'review_user_id' => $reviewer->user_id,
			'review_date' => \XF::$time
		];
		if ($warningId)
		{
			$set['warning_id'] = $warningId;
		}

		$db->update(self::TABLE, $set, 'log_id IN (' . $db->quote($logIds) . ')');
		$this->addActionsBulk($logIds, self::statusToAction($status), $reviewer->user_id, $reviewer->username);
		Listener::clearPendingCache();

		return count($logIds);
	}

	public function bulkApprove(array $logIds, User $reviewer)
	{
		return $this->markReviewedByIds($logIds, 'approved', $reviewer, true);
	}

	/**
	 * Marks the related audit entries as "Warned" when a new warning is saved.
	 */
	public function markWarnedFromWarning(\XF\Entity\Warning $warning, $sessionLogId = 0)
	{
		$db = $this->db();
		$ids = [];

		if (in_array($warning->content_type, ['profile_post', 'profile_post_comment'], true))
		{
			$ids = $db->fetchAllColumn(
				'SELECT log_id FROM ' . self::TABLE . '
					WHERE content_type = ? AND content_id = ? AND is_reviewed = 0
					LIMIT 200',
				[$warning->content_type, $warning->content_id]
			);
		}

		if ($sessionLogId)
		{
			$ownerId = $db->fetchOne(
				'SELECT content_user_id FROM ' . self::TABLE . ' WHERE log_id = ?',
				$sessionLogId
			);
			if ($ownerId !== false && (int) $ownerId === (int) $warning->user_id)
			{
				$ids[] = $sessionLogId;
			}
		}

		if (!$ids)
		{
			return;
		}

		$warner = $this->em->find('XF:User', $warning->warning_user_id);
		if (!$warner)
		{
			return;
		}

		$this->markReviewedByIds($ids, 'warned', $warner, false, $warning->warning_id);
	}

	// ---------------------------------------------------------- geri getirme

	/**
	 * Restores deleted content or reverts edited content to its previous text.
	 * Done as a moderator, so no new audit entry is created.
	 */
	public function restore(LogEntity $log, &$error = null)
	{
		$content = $log->Content;

		if ($log->action === 'edit')
		{
			if (!$content)
			{
				$error = \XF::phrase('fdjs_ppm_restore_failed_content_missing');
				return false;
			}

			if ($content->message !== $log->old_message)
			{
				$content->message = $log->old_message;
				if (!$content->save(false))
				{
					$error = $this->firstError($content);
					return false;
				}
			}
		}
		else if ($content)
		{
			if ($content->message_state === 'deleted')
			{
				$content->message_state = 'visible';
				if (!$content->save(false))
				{
					$error = $this->firstError($content);
					return false;
				}

				// The entity extension may already have marked this entry as "Restored".
				$currentStatus = $this->db()->fetchOne(
					'SELECT status FROM ' . self::TABLE . ' WHERE log_id = ?',
					$log->log_id
				);
				if ($currentStatus === 'restored')
				{
					return true;
				}
			}
		}
		else
		{
			$newId = $log->isComment()
				? $this->recreateComment($log, $error)
				: $this->recreateProfilePost($log, $error);

			if (!$newId)
			{
				return false;
			}

			$log->content_id = $newId;
			if (!$log->isComment())
			{
				$log->profile_post_id = $newId;
			}
		}

		$this->markReviewed($log, 'restored');

		return true;
	}

	protected function recreateProfilePost(LogEntity $log, &$error = null)
	{
		/** @var \XF\Entity\User|null $profileUser */
		$profileUser = $this->em->find('XF:User', $log->profile_user_id);
		if (!$profileUser)
		{
			$error = \XF::phrase('fdjs_ppm_restore_failed_profile_missing');
			return 0;
		}

		/** @var \XF\Entity\ProfilePost $profilePost */
		$profilePost = $this->em->create('XF:ProfilePost');
		$profilePost->profile_user_id = $log->profile_user_id;
		$profilePost->user_id = $log->content_user_id;
		$profilePost->username = $log->content_username ?: '-';
		$profilePost->post_date = $log->content_date ?: \XF::$time;
		$profilePost->message = $log->old_message;
		$profilePost->message_state = 'visible';
		$profilePost->hydrateRelation('ProfileUser', $profileUser);

		if (!$profilePost->save(false))
		{
			$error = $this->firstError($profilePost);
			return 0;
		}

		return $profilePost->profile_post_id;
	}

	protected function recreateComment(LogEntity $log, &$error = null)
	{
		/** @var \XF\Entity\ProfilePost|null $profilePost */
		$profilePost = $this->em->find('XF:ProfilePost', $log->profile_post_id);
		if (!$profilePost)
		{
			$error = \XF::phrase('fdjs_ppm_restore_failed_parent_missing');
			return 0;
		}

		/** @var \XF\Entity\ProfilePostComment $comment */
		$comment = $this->em->create('XF:ProfilePostComment');
		$comment->profile_post_id = $profilePost->profile_post_id;
		$comment->user_id = $log->content_user_id;
		$comment->username = $log->content_username ?: '-';
		$comment->comment_date = $log->content_date ?: \XF::$time;
		$comment->message = $log->old_message;
		$comment->message_state = 'visible';
		$comment->hydrateRelation('ProfilePost', $profilePost);

		if (!$comment->save(false))
		{
			$error = $this->firstError($comment);
			return 0;
		}

		return $comment->profile_post_comment_id;
	}

	protected function firstError(\XF\Mvc\Entity\Entity $entity)
	{
		$errors = $entity->getErrors();
		return $errors ? reset($errors) : \XF::phrase('unexpected_error_occurred');
	}

	// -------------------------------------------------------------- temizlik

	public function pruneBatch($cutoff, $batchSize = 500)
	{
		return $this->db()->query(
			'DELETE FROM ' . self::TABLE . ' WHERE log_date < ? ORDER BY log_date LIMIT ' . (int) $batchSize,
			$cutoff
		)->rowsAffected();
	}

	public function pruneActionBatch($cutoff, $batchSize = 500)
	{
		return $this->db()->query(
			'DELETE FROM ' . self::TABLE_ACTION . ' WHERE action_date < ? ORDER BY action_date LIMIT ' . (int) $batchSize,
			$cutoff
		)->rowsAffected();
	}

	/**
	 * IP purge: walks primary-key ranges instead of scanning the table.
	 *
	 * @return int next start log_id (0 = done)
	 */
	public function purgeIpRange($startId, $rangeSize = 5000)
	{
		$db = $this->db();
		$maxId = (int) $db->fetchOne('SELECT MAX(log_id) FROM ' . self::TABLE);
		if (!$maxId || $startId > $maxId)
		{
			return 0;
		}

		$endId = $startId + $rangeSize;
		$db->query(
			"UPDATE " . self::TABLE . " SET ip_address = '' WHERE log_id >= ? AND log_id < ? AND ip_address <> ''",
			[$startId, $endId]
		);

		return $endId > $maxId ? 0 : $endId;
	}
}
