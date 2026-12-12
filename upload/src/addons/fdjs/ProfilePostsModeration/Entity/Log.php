<?php

namespace fdjs\ProfilePostsModeration\Entity;

use XF\Mvc\Entity\Entity;
use XF\Mvc\Entity\Structure;

/**
 * COLUMNS
 * @property int|null $log_id
 * @property string $action
 * @property string $content_type
 * @property int $content_id
 * @property int $profile_post_id
 * @property int $profile_user_id
 * @property int $content_user_id
 * @property string $content_username
 * @property int $actor_user_id
 * @property string $actor_username
 * @property int $content_date
 * @property string $old_message
 * @property string|null $new_message
 * @property int $edit_number
 * @property int $log_date
 * @property string $ip_address
 * @property string $status
 * @property bool $is_reviewed
 * @property int $review_user_id
 * @property int $review_date
 * @property int $warning_id
 * @property string $flags
 * @property bool $is_suspicious
 * @property string $delete_reason
 *
 * GETTERS
 * @property \XF\Entity\ProfilePost|\XF\Entity\ProfilePostComment|null $Content
 * @property string $ip_string
 *
 * RELATIONS
 * @property \XF\Entity\User|null $User
 * @property \XF\Entity\User|null $Actor
 * @property \XF\Entity\User|null $ProfileUser
 * @property \XF\Entity\User|null $Reviewer
 */
class Log extends Entity
{
	/** @var Entity|null */
	protected $fdjsContent = null;

	/** @var bool */
	protected $fdjsContentLoaded = false;

	public function isComment()
	{
		return $this->content_type === 'profile_post_comment';
	}

	public function getContentEntityName()
	{
		return $this->isComment() ? 'XF:ProfilePostComment' : 'XF:ProfilePost';
	}

	public function setContent(Entity $content = null)
	{
		$this->fdjsContent = $content;
		$this->fdjsContentLoaded = true;
	}

	/**
	 * @return \XF\Entity\ProfilePost|\XF\Entity\ProfilePostComment|null
	 */
	public function getContent()
	{
		if (!$this->fdjsContentLoaded)
		{
			$this->fdjsContent = $this->_em->find($this->getContentEntityName(), $this->content_id);
			$this->fdjsContentLoaded = true;
		}

		return $this->fdjsContent;
	}

	/**
	 * @return string visible | moderated | deleted | missing
	 */
	public function getContentState()
	{
		$content = $this->getContent();
		return $content ? $content->message_state : 'missing';
	}

	public function getContentLink()
	{
		$content = $this->getContent();
		if (!$content)
		{
			return '';
		}

		$router = $this->app()->router('public');

		return $this->isComment()
			? $router->buildLink('profile-posts/comments', $content)
			: $router->buildLink('profile-posts', $content);
	}

	public function getIpString()
	{
		if (!$this->ip_address)
		{
			return '';
		}

		$ip = \XF\Util\Ip::convertIpBinaryToString($this->ip_address);
		return $ip ?: '';
	}

	/**
	 * @return string[]
	 */
	public function getFlagList()
	{
		return $this->flags === '' ? [] : explode(',', $this->flags);
	}

	/**
	 * @return \XF\Phrase[]
	 */
	public function getFlagLabels()
	{
		$labels = [];
		foreach ($this->getFlagList() AS $flag)
		{
			$labels[$flag] = \XF::phrase('fdjs_ppm_flag_' . $flag);
		}

		return $labels;
	}

	/** @var array|null */
	protected $fdjsDiff = null;

	/** @var \fdjs\ProfilePostsModeration\Entity\Action[] */
	protected $fdjsActions = [];

	public function setActions(array $actions)
	{
		$this->fdjsActions = $actions;
	}

	/**
	 * Actions / notes batch-loaded by the controller.
	 *
	 * @return \fdjs\ProfilePostsModeration\Entity\Action[]
	 */
	public function getActions()
	{
		return $this->fdjsActions;
	}

	/**
	 * Word-level diff: [['type' => e|d|i, 'text' => '...'], ...]
	 */
	public function getDiff()
	{
		if ($this->fdjsDiff !== null)
		{
			return $this->fdjsDiff;
		}

		$old = (string) $this->old_message;
		$new = (string) $this->new_message;

		// Fall back to a line diff for very long texts.
		$type = (strlen($old) + strlen($new) > 40000) ? \XF\Diff::DIFF_TYPE_LINE : \XF\Diff::DIFF_TYPE_WORD;
		$glue = $type === \XF\Diff::DIFF_TYPE_LINE ? "\n" : '';

		$diff = new \XF\Diff();
		$parts = [];
		foreach ($diff->findDifferences($old, $new, $type) AS $part)
		{
			$text = implode($glue, $part[1]);
			if ($glue && $text !== '')
			{
				$text .= "\n";
			}
			$parts[] = ['type' => $part[0], 'text' => $text];
		}

		$this->fdjsDiff = $parts;
		return $parts;
	}

	public function getListRoute()
	{
		return $this->action === 'delete' ? 'pp-moderation/deleted' : 'pp-moderation/edited';
	}

	public static function getStructure(Structure $structure)
	{
		$structure->table = 'xf_fdjs_ppm_log';
		$structure->shortName = 'fdjs\ProfilePostsModeration:Log';
		$structure->primaryKey = 'log_id';

		$structure->columns = [
			'log_id' => ['type' => self::UINT, 'autoIncrement' => true, 'nullable' => true],
			'action' => ['type' => self::STR, 'required' => true, 'allowedValues' => ['delete', 'edit']],
			'content_type' => ['type' => self::BINARY, 'maxLength' => 25, 'required' => true],
			'content_id' => ['type' => self::UINT, 'required' => true],
			'profile_post_id' => ['type' => self::UINT, 'default' => 0],
			'profile_user_id' => ['type' => self::UINT, 'default' => 0],
			'content_user_id' => ['type' => self::UINT, 'default' => 0],
			'content_username' => ['type' => self::STR, 'maxLength' => 50, 'default' => ''],
			'actor_user_id' => ['type' => self::UINT, 'default' => 0],
			'actor_username' => ['type' => self::STR, 'maxLength' => 50, 'default' => ''],
			'content_date' => ['type' => self::UINT, 'default' => 0],
			'old_message' => ['type' => self::STR, 'default' => ''],
			'new_message' => ['type' => self::STR, 'nullable' => true, 'default' => null],
			'edit_number' => ['type' => self::UINT, 'default' => 0],
			'log_date' => ['type' => self::UINT, 'default' => \XF::$time],
			'ip_address' => ['type' => self::BINARY, 'maxLength' => 16, 'default' => ''],
			'status' => [
				'type' => self::STR,
				'default' => 'pending',
				'allowedValues' => ['pending', 'approved', 'warned', 'restored']
			],
			'is_reviewed' => ['type' => self::BOOL, 'default' => false],
			'review_user_id' => ['type' => self::UINT, 'default' => 0],
			'review_date' => ['type' => self::UINT, 'default' => 0],
			'warning_id' => ['type' => self::UINT, 'default' => 0],
			'flags' => ['type' => self::BINARY, 'maxLength' => 100, 'default' => ''],
			'is_suspicious' => ['type' => self::BOOL, 'default' => false],
			'delete_reason' => ['type' => self::STR, 'maxLength' => 100, 'default' => '']
		];

		$structure->getters = [
			'Content' => ['getter' => 'getContent', 'cache' => false],
			'ip_string' => true
		];

		$structure->relations = [
			'User' => [
				'entity' => 'XF:User',
				'type' => self::TO_ONE,
				'conditions' => [['user_id', '=', '$content_user_id']],
				'primary' => true
			],
			'Actor' => [
				'entity' => 'XF:User',
				'type' => self::TO_ONE,
				'conditions' => [['user_id', '=', '$actor_user_id']],
				'primary' => true
			],
			'ProfileUser' => [
				'entity' => 'XF:User',
				'type' => self::TO_ONE,
				'conditions' => [['user_id', '=', '$profile_user_id']],
				'primary' => true
			],
			'Reviewer' => [
				'entity' => 'XF:User',
				'type' => self::TO_ONE,
				'conditions' => [['user_id', '=', '$review_user_id']],
				'primary' => true
			]
		];

		return $structure;
	}
}
