<?php

namespace fdjs\ProfilePostsModeration;

use XF\AddOn\AbstractSetup;
use XF\AddOn\StepRunnerInstallTrait;
use XF\AddOn\StepRunnerUninstallTrait;
use XF\AddOn\StepRunnerUpgradeTrait;
use XF\Db\Schema\Alter;
use XF\Db\Schema\Create;

class Setup extends AbstractSetup
{
	use StepRunnerInstallTrait;
	use StepRunnerUpgradeTrait;
	use StepRunnerUninstallTrait;

	// ---------------------------------------------------------------- install

	public function installStep1()
	{
		$this->schemaManager()->createTable('xf_fdjs_ppm_log', function (Create $table)
		{
			$table->addColumn('log_id', 'int')->autoIncrement();
			$table->addColumn('action', 'enum')->values(['delete', 'edit']);
			$table->addColumn('content_type', 'varbinary', 25);
			$table->addColumn('content_id', 'int');
			$table->addColumn('profile_post_id', 'int')->setDefault(0);
			$table->addColumn('profile_user_id', 'int')->setDefault(0);
			$table->addColumn('content_user_id', 'int')->setDefault(0);
			$table->addColumn('content_username', 'varchar', 50)->setDefault('');
			$table->addColumn('actor_user_id', 'int')->setDefault(0);
			$table->addColumn('actor_username', 'varchar', 50)->setDefault('');
			$table->addColumn('content_date', 'int')->setDefault(0);
			$table->addColumn('old_message', 'mediumtext');
			$table->addColumn('new_message', 'mediumtext')->nullable();
			$table->addColumn('edit_number', 'smallint')->setDefault(0);
			$table->addColumn('log_date', 'int')->setDefault(0);
			$table->addColumn('ip_address', 'varbinary', 16)->setDefault('');
			$table->addColumn('status', 'enum')->values(['pending', 'approved', 'warned', 'restored'])->setDefault('pending');
			$table->addColumn('is_reviewed', 'tinyint', 3)->setDefault(0);
			$table->addColumn('review_user_id', 'int')->setDefault(0);
			$table->addColumn('review_date', 'int')->setDefault(0);
			$table->addColumn('warning_id', 'int')->setDefault(0);

			$this->addLog110Columns($table);
			$this->addLog140Columns($table);

			$table->addKey(['action', 'is_reviewed', 'log_id'], 'action_reviewed_log');
			$table->addKey(['content_type', 'content_id'], 'content');
			$table->addKey('log_date', 'log_date');

			$this->addLog110Keys($table);
		});
	}

	public function installStep2()
	{
		$this->schemaManager()->createTable('xf_fdjs_ppm_edit_count', function (Create $table)
		{
			$table->addColumn('content_type', 'varbinary', 25);
			$table->addColumn('content_id', 'int');
			$table->addColumn('edit_count', 'smallint')->setDefault(0);
			$table->addPrimaryKey(['content_type', 'content_id']);
		});
	}

	public function installStep3()
	{
		$this->createActionTable();
	}

	public function installStep4()
	{
		// Audit page: everyone who can hard-delete profile posts.
		$this->applyGlobalPermission('profilePost', 'fdjsPpmModerate', 'profilePost', 'deleteAny');

		// Edit allowance: 1 for everyone who can edit their own posts.
		$this->applyGlobalPermissionInt('profilePost', 'fdjsPpmEditLimit', 1, 'profilePost', 'editOwn');

		// Moderator action history: Administrative group.
		$this->grantAdminGroupActionLog();

		$this->enqueuePermissionRebuild();
	}

	// ---------------------------------------------------------------- upgrade

	/**
	 * 1.1.0: review notes + action history, suspicious flags, filter indexes.
	 */
	public function upgrade1010070Step1()
	{
		$this->schemaManager()->alterTable('xf_fdjs_ppm_log', function (Alter $table)
		{
			$this->addLog110Columns($table);
			$this->addLog110Keys($table);
		});
	}

	public function upgrade1010070Step2()
	{
		$this->createActionTable();

		// Copy reviews made in earlier versions into the action history.
		$this->db()->query("
			INSERT INTO xf_fdjs_ppm_action (log_id, user_id, username, action, note, action_date)
			SELECT log.log_id, log.review_user_id, IFNULL(user.username, ''),
				CASE log.status WHEN 'approved' THEN 'approve' WHEN 'warned' THEN 'warn' ELSE 'restore' END,
				'', log.review_date
			FROM xf_fdjs_ppm_log AS log
			LEFT JOIN xf_user AS user ON (user.user_id = log.review_user_id)
			WHERE log.is_reviewed = 1
		");
	}

	public function upgrade1010070Step3()
	{
		// Move the old global option ("0 = unlimited") to the per-group permission ("-1 = unlimited").
		$old = $this->db()->fetchOne("SELECT option_value FROM xf_option WHERE option_id = 'fdjsPpmEditLimit'");
		$old = ($old === false || $old === null) ? 1 : (int) $old;
		$value = $old <= 0 ? -1 : $old;

		$this->applyGlobalPermissionInt('profilePost', 'fdjsPpmEditLimit', $value, 'profilePost', 'editOwn');
		$this->grantAdminGroupActionLog();
		$this->enqueuePermissionRebuild();
	}

	/**
	 * 1.3.0: claim system removed; drop the columns added in 1.2.x.
	 */
	public function upgrade1030070Step1()
	{
		$sm = $this->schemaManager();
		$drop = [];
		foreach (['claim_user_id', 'claim_date'] AS $column)
		{
			if ($sm->columnExists('xf_fdjs_ppm_log', $column))
			{
				$drop[] = $column;
			}
		}

		if ($drop)
		{
			$sm->alterTable('xf_fdjs_ppm_log', function (Alter $table) use ($drop)
			{
				$table->dropColumns($drop);
			});
		}
	}

	/**
	 * 1.4.0: deletion reason entered by the user.
	 */
	public function upgrade1040070Step1()
	{
		$sm = $this->schemaManager();
		if (!$sm->columnExists('xf_fdjs_ppm_log', 'delete_reason'))
		{
			$sm->alterTable('xf_fdjs_ppm_log', function (Alter $table)
			{
				$this->addLog140Columns($table);
			});
		}

		// For content that is still deleted, copy the reason from XenForo's deletion log.
		$this->db()->query("
			UPDATE xf_fdjs_ppm_log AS log
			INNER JOIN xf_deletion_log AS dl
				ON (dl.content_type = log.content_type AND dl.content_id = log.content_id)
			SET log.delete_reason = dl.delete_reason
			WHERE log.action = 'delete' AND log.delete_reason = ''
		");
	}

	// -------------------------------------------------------------- uninstall

	public function uninstallStep1()
	{
		$sm = $this->schemaManager();
		$sm->dropTable('xf_fdjs_ppm_log');
		$sm->dropTable('xf_fdjs_ppm_edit_count');
		$sm->dropTable('xf_fdjs_ppm_action');
	}

	public function uninstallStep2()
	{
		$this->db()->delete(
			'xf_permission_entry',
			"permission_group_id = 'profilePost' AND permission_id IN ('fdjsPpmModerate', 'fdjsPpmEditLimit', 'fdjsPpmViewActions')"
		);
	}

	// ---------------------------------------------------------------- helpers

	/**
	 * @param Create|Alter $table
	 */
	protected function addLog110Columns($table)
	{
		$table->addColumn('flags', 'varbinary', 100)->setDefault('');
		$table->addColumn('is_suspicious', 'tinyint', 3)->setDefault(0);
	}

	/**
	 * @param Create|Alter $table
	 */
	protected function addLog140Columns($table)
	{
		$table->addColumn('delete_reason', 'varchar', 100)->setDefault('');
	}

	/**
	 * @param Create|Alter $table
	 */
	protected function addLog110Keys($table)
	{
		// Filter indexes: each one supports keyset pagination on its own.
		$table->addKey(['content_user_id', 'log_id'], 'content_user_log');
		$table->addKey(['profile_user_id', 'log_id'], 'profile_user_log');
		$table->addKey(['review_user_id', 'log_id'], 'review_user_log');
		$table->addKey(['action', 'is_reviewed', 'is_suspicious', 'log_id'], 'action_reviewed_suspicious');
	}

	protected function createActionTable()
	{
		$this->schemaManager()->createTable('xf_fdjs_ppm_action', function (Create $table)
		{
			$table->addColumn('action_id', 'int')->autoIncrement();
			$table->addColumn('log_id', 'int');
			$table->addColumn('user_id', 'int')->setDefault(0);
			$table->addColumn('username', 'varchar', 50)->setDefault('');
			$table->addColumn('action', 'enum')->values(['approve', 'warn', 'restore', 'note']);
			$table->addColumn('note', 'text');
			$table->addColumn('action_date', 'int')->setDefault(0);

			$table->addKey(['log_id', 'action_id'], 'log_action');
			$table->addKey(['user_id', 'action_id'], 'user_action');
			$table->addKey('action_date', 'action_date');
		});
	}

	protected function grantAdminGroupActionLog()
	{
		// 3 = default "Administrative" group
		$this->db()->query("
			REPLACE INTO xf_permission_entry
				(user_group_id, user_id, permission_group_id, permission_id, permission_value, permission_value_int)
			SELECT user_group_id, 0, 'profilePost', 'fdjsPpmViewActions', 'allow', 0
			FROM xf_user_group
			WHERE user_group_id = 3
		");
	}

	protected function enqueuePermissionRebuild()
	{
		\XF::app()->jobManager()->enqueueUnique('permissionRebuild', 'XF:PermissionRebuild', [], false);
	}
}
