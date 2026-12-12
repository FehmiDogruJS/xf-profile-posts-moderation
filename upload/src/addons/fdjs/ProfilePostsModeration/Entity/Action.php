<?php

namespace fdjs\ProfilePostsModeration\Entity;

use XF\Mvc\Entity\Entity;
use XF\Mvc\Entity\Structure;

/**
 * Moderator action or review note.
 *
 * @property int|null $action_id
 * @property int $log_id
 * @property int $user_id
 * @property string $username
 * @property string $action approve | warn | restore | note
 * @property string $note
 * @property int $action_date
 *
 * @property \XF\Entity\User|null $User
 * @property Log|null $Log
 */
class Action extends Entity
{
	public function getActionLabel()
	{
		return \XF::phrase('fdjs_ppm_action_' . $this->action);
	}

	public static function getStructure(Structure $structure)
	{
		$structure->table = 'xf_fdjs_ppm_action';
		$structure->shortName = 'fdjs\ProfilePostsModeration:Action';
		$structure->primaryKey = 'action_id';

		$structure->columns = [
			'action_id' => ['type' => self::UINT, 'autoIncrement' => true, 'nullable' => true],
			'log_id' => ['type' => self::UINT, 'required' => true],
			'user_id' => ['type' => self::UINT, 'default' => 0],
			'username' => ['type' => self::STR, 'maxLength' => 50, 'default' => ''],
			'action' => ['type' => self::STR, 'required' => true, 'allowedValues' => ['approve', 'warn', 'restore', 'note']],
			'note' => ['type' => self::STR, 'default' => ''],
			'action_date' => ['type' => self::UINT, 'default' => \XF::$time]
		];

		$structure->relations = [
			'User' => [
				'entity' => 'XF:User',
				'type' => self::TO_ONE,
				'conditions' => 'user_id',
				'primary' => true
			],
			'Log' => [
				'entity' => 'fdjs\ProfilePostsModeration:Log',
				'type' => self::TO_ONE,
				'conditions' => 'log_id',
				'primary' => true
			]
		];

		return $structure;
	}
}
