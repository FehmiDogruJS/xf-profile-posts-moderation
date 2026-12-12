<?php

namespace fdjs\ProfilePostsModeration\Pub\Controller;

use fdjs\ProfilePostsModeration\Listener;
use XF\Mvc\ParameterBag;
use XF\Pub\Controller\AbstractController;

class Audit extends AbstractController
{
	const PER_PAGE = 25;
	const NOTE_MAX_LENGTH = 2000;

	protected function preDispatchController($action, ParameterBag $params)
	{
		$this->assertRegistrationRequired();

		if (!\XF::visitor()->hasPermission('profilePost', 'fdjsPpmModerate'))
		{
			throw $this->exception($this->noPermission());
		}
	}

	public function actionIndex(ParameterBag $params)
	{
		if ($params->log_id)
		{
			return $this->redirect($this->buildLink('pp-moderation/history', ['log_id' => $params->log_id]));
		}

		// If only edit entries are pending, open that list directly.
		$repo = $this->getLogRepo();
		if (!$repo->countPending('delete') && $repo->countPending('edit'))
		{
			return $this->redirect($this->buildLink('pp-moderation/edited'));
		}

		return $this->redirect($this->buildLink('pp-moderation/deleted'));
	}

	public function actionDeleted()
	{
		return $this->renderList('delete');
	}

	public function actionEdited()
	{
		return $this->renderList('edit');
	}

	protected function renderList($action)
	{
		$state = $this->filter('state', 'str') === 'reviewed' ? 'reviewed' : 'pending';
		$before = $this->filter('before', 'uint');
		$after = $before ? 0 : $this->filter('after', 'uint');

		$repo = $this->getLogRepo();
		$filter = $this->getLogFilters($state === 'reviewed');

		if ($filter['noResults'])
		{
			$page = ['items' => [], 'newerId' => 0, 'olderId' => 0];
		}
		else
		{
			$page = $repo->fetchLogPage($action, $state === 'reviewed', $filter['conditions'], $before, $after, self::PER_PAGE);
		}

		$logs = $page['items'];
		if ($logs)
		{
			$notes = $repo->getActionsForLogs(array_keys($logs), true);
			foreach ($logs AS $logId => $log)
			{
				$log->setActions(isset($notes[$logId]) ? $notes[$logId] : []);
			}
		}

		$baseParams = $filter['linkParams'];
		if ($state === 'reviewed')
		{
			$baseParams['state'] = 'reviewed';
		}

		$pendingDelete = $repo->countPending('delete');
		$pendingEdit = $repo->countPending('edit');
		Listener::storePendingCounts($pendingDelete, $pendingEdit);

		$listRoute = $action === 'delete' ? 'pp-moderation/deleted' : 'pp-moderation/edited';

		$viewParams = [
			'action' => $action,
			'listRoute' => $listRoute,
			'state' => $state,
			'logs' => $logs,
			'filter' => $filter,
			'pendingCount' => $action === 'delete' ? $pendingDelete : $pendingEdit,
			'pendingDelete' => $pendingDelete,
			'pendingEdit' => $pendingEdit,
			'baseParams' => $baseParams,
			'pendingTabParams' => $filter['linkParamsPending'],
			'clearFilterParams' => $state === 'reviewed' ? ['state' => 'reviewed'] : [],
			'reviewedTabParams' => $filter['linkParams'] + ['state' => 'reviewed'],
			'newerParams' => $page['newerId'] ? $baseParams + ['after' => $page['newerId']] : null,
			'olderParams' => $page['olderId'] ? $baseParams + ['before' => $page['olderId']] : null,
			'canViewActions' => $this->canViewActions()
		];

		return $this->view('fdjs\ProfilePostsModeration:Audit\Listing', 'fdjs_ppm_list', $viewParams);
	}

	/**
	 * Reads filter input; resolves usernames to IDs and dates to a log_id range.
	 */
	protected function getLogFilters($reviewed)
	{
		$input = [
			'username' => trim($this->filter('username', 'str')),
			'profile_username' => trim($this->filter('profile_username', 'str')),
			'reviewer_username' => $reviewed ? trim($this->filter('reviewer_username', 'str')) : '',
			'from' => $this->filter('from', 'str'),
			'to' => $this->filter('to', 'str'),
			'status' => $reviewed ? $this->filter('status', 'str') : '',
			'type' => $this->filter('type', 'str'),
			'suspicious' => $this->filter('suspicious', 'bool')
		];

		if (!in_array($input['status'], ['approved', 'warned', 'restored'], true))
		{
			$input['status'] = '';
		}
		if (!in_array($input['type'], ['post', 'comment'], true))
		{
			$input['type'] = '';
		}

		$conditions = [];
		$errors = [];
		$noResults = false;

		foreach ([
			'username' => 'content_user_id',
			'profile_username' => 'profile_user_id',
			'reviewer_username' => 'review_user_id'
		] AS $field => $conditionKey)
		{
			if ($input[$field] === '')
			{
				continue;
			}

			/** @var \XF\Entity\User|null $user */
			$user = $this->em()->findOne('XF:User', ['username' => $input[$field]]);
			if ($user)
			{
				$conditions[$conditionKey] = $user->user_id;
			}
			else
			{
				$errors[] = \XF::phrase('fdjs_ppm_user_x_not_found', ['name' => $input[$field]]);
				$noResults = true;
			}
		}

		if ($input['status'])
		{
			$conditions['status'] = $input['status'];
		}
		if ($input['type'])
		{
			$conditions['content_type'] = $input['type'] === 'comment' ? 'profile_post_comment' : 'profile_post';
		}
		if ($input['suspicious'])
		{
			$conditions['suspicious'] = true;
		}

		$from = $input['from'] !== '' ? $this->filter('from', 'datetime') : 0;
		$to = $input['to'] !== '' ? $this->filter('to', 'datetime') : 0;
		if ($from || $to)
		{
			$bounds = $this->getLogRepo()->getLogIdBoundsForDates($from, $to ? $to + 86400 : 0);
			if ($bounds === false)
			{
				$noResults = true;
			}
			else
			{
				if ($bounds[0])
				{
					$conditions['min_log_id'] = $bounds[0];
				}
				if ($bounds[1])
				{
					$conditions['max_log_id'] = $bounds[1];
				}
			}
		}

		$linkParams = [];
		foreach ($input AS $key => $value)
		{
			if ($value !== '' && $value !== false)
			{
				$linkParams[$key] = $value === true ? 1 : $value;
			}
		}

		// Review-only filters are not carried over to the Pending tab.
		$linkParamsPending = $linkParams;
		unset($linkParamsPending['status'], $linkParamsPending['reviewer_username']);


		return [
			'input' => $input,
			'conditions' => $conditions,
			'errors' => $errors,
			'noResults' => $noResults,
			'active' => (bool) $linkParams,
			'linkParams' => $linkParams,
			'linkParamsPending' => $linkParamsPending
		];
	}

	/**
	 * The filter form is POSTed and redirected to the list with query parameters.
	 * (GET forms lose the route when friendly URLs are disabled.)
	 */
	public function actionFilter()
	{
		$this->assertPostOnly();

		$target = $this->filter('target', 'str');
		$params = [];

		if ($target === 'actions')
		{
			foreach (['moderator', 'type'] AS $key)
			{
				$value = trim($this->filter($key, 'str'));
				if ($value !== '')
				{
					$params[$key] = $value;
				}
			}

			return $this->redirect($this->buildLink('pp-moderation/actions', null, $params));
		}

		foreach (['username', 'profile_username', 'reviewer_username', 'from', 'to', 'status', 'type'] AS $key)
		{
			$value = trim($this->filter($key, 'str'));
			if ($value !== '')
			{
				$params[$key] = $value;
			}
		}
		if ($this->filter('suspicious', 'bool'))
		{
			$params['suspicious'] = 1;
		}
		if ($this->filter('state', 'str') === 'reviewed')
		{
			$params['state'] = 'reviewed';
		}

		$route = $target === 'edit' ? 'pp-moderation/edited' : 'pp-moderation/deleted';

		return $this->redirect($this->buildLink($route, null, $params));
	}

	public function actionApprove(ParameterBag $params)
	{
		$this->assertPostOnly();

		$log = $this->assertLogExists($params->log_id);
		if (!$log->is_reviewed)
		{
			$this->getLogRepo()->markReviewed($log, 'approved');
		}

		return $this->redirect($this->getDynamicRedirect($this->buildLink($log->getListRoute())));
	}

	public function actionBulkApprove()
	{
		$this->assertPostOnly();

		$ids = $this->filter('log_ids', 'array-uint');
		$ids = array_slice(array_unique(array_filter($ids)), 0, 500);
		if (!$ids)
		{
			return $this->error(\XF::phrase('fdjs_ppm_no_selection'));
		}

		$this->getLogRepo()->bulkApprove($ids, \XF::visitor());

		return $this->redirect($this->getDynamicRedirect($this->buildLink('pp-moderation/deleted')));
	}

	public function actionRestore(ParameterBag $params)
	{
		$log = $this->assertLogExists($params->log_id);

		if ($this->isPost())
		{
			$note = $this->getNoteInput();
			if ($note instanceof \XF\Mvc\Reply\AbstractReply)
			{
				return $note;
			}

			$repo = $this->getLogRepo();
			$error = null;
			if (!$repo->restore($log, $error))
			{
				return $this->error($error);
			}

			if ($note !== '')
			{
				$repo->addNote($log, \XF::visitor(), $note);
			}

			return $this->redirect($this->getDynamicRedirect($this->buildLink($log->getListRoute())));
		}

		return $this->view('fdjs\ProfilePostsModeration:Audit\Restore', 'fdjs_ppm_restore_confirm', [
			'log' => $log
		]);
	}

	public function actionNote(ParameterBag $params)
	{
		$log = $this->assertLogExists($params->log_id);

		if ($this->isPost())
		{
			$note = $this->getNoteInput();
			if ($note instanceof \XF\Mvc\Reply\AbstractReply)
			{
				return $note;
			}
			if ($note === '')
			{
				return $this->error(\XF::phrase('fdjs_ppm_note_empty'));
			}

			$this->getLogRepo()->addNote($log, \XF::visitor(), $note);

			return $this->redirect($this->getDynamicRedirect($this->buildLink($log->getListRoute())));
		}

		return $this->view('fdjs\ProfilePostsModeration:Audit\Note', 'fdjs_ppm_note', [
			'log' => $log,
			'maxLength' => self::NOTE_MAX_LENGTH
		]);
	}

	/**
	 * @return string|\XF\Mvc\Reply\AbstractReply
	 */
	protected function getNoteInput()
	{
		$note = trim($this->filter('note', 'str'));
		if (utf8_strlen($note) > self::NOTE_MAX_LENGTH)
		{
			return $this->error(\XF::phrase('fdjs_ppm_note_too_long', ['max' => self::NOTE_MAX_LENGTH]));
		}

		return $note;
	}

	/**
	 * Redirects to XenForo's own warning flow. When the warning is saved,
	 * the Warning entity extension marks this entry as "Warned".
	 */
	public function actionWarn(ParameterBag $params)
	{
		$log = $this->assertLogExists($params->log_id, ['User']);
		$content = $log->Content;
		$link = null;

		if ($content
			&& $content->user_id
			&& $this->app()->getContentTypeFieldValue($log->content_type, 'warning_handler_class')
			&& method_exists($content, 'canWarn')
			&& $content->canWarn()
		)
		{
			$link = $log->isComment()
				? $this->buildLink('profile-posts/comments/warn', $content)
				: $this->buildLink('profile-posts/warn', $content);
		}
		else if ($log->User && $log->User->canWarn())
		{
			// If the content is gone (or cannot be warned), warn the member directly.
			$link = $this->buildLink('members/warn', $log->User);
		}

		if (!$link)
		{
			return $this->error(\XF::phrase('fdjs_ppm_cannot_warn_user'));
		}

		$session = $this->session();
		$session->set('fdjsPpmWarnLog', [
			'log_id' => $log->log_id,
			'time' => \XF::$time
		]);
		$session->save();

		return $this->redirect($link);
	}

	public function actionHistory(ParameterBag $params)
	{
		$log = $this->assertLogExists($params->log_id);
		$repo = $this->getLogRepo();

		$entries = $repo->findHistory($log)->fetch();
		$actions = $entries->count() ? $repo->getActionsForLogs(array_keys($entries->toArray())) : [];
		foreach ($entries AS $entryId => $entry)
		{
			$entry->setActions(isset($actions[$entryId]) ? $actions[$entryId] : []);
		}

		return $this->view('fdjs\ProfilePostsModeration:Audit\History', 'fdjs_ppm_history', [
			'log' => $log,
			'entries' => $entries,
			'current' => $log->Content,
			'listRoute' => $log->getListRoute()
		]);
	}

	// ------------------------------------------------ moderator action history

	protected function canViewActions()
	{
		return (bool) \XF::visitor()->hasPermission('profilePost', 'fdjsPpmViewActions');
	}

	public function actionActions()
	{
		if (!$this->canViewActions())
		{
			return $this->noPermission();
		}

		$before = $this->filter('before', 'uint');
		$after = $before ? 0 : $this->filter('after', 'uint');

		$input = [
			'moderator' => trim($this->filter('moderator', 'str')),
			'type' => $this->filter('type', 'str')
		];
		if (!in_array($input['type'], ['approve', 'warn', 'restore', 'note'], true))
		{
			$input['type'] = '';
		}

		$conditions = [];
		$errors = [];
		$noResults = false;

		if ($input['moderator'] !== '')
		{
			/** @var \XF\Entity\User|null $user */
			$user = $this->em()->findOne('XF:User', ['username' => $input['moderator']]);
			if ($user)
			{
				$conditions['user_id'] = $user->user_id;
			}
			else
			{
				$errors[] = \XF::phrase('fdjs_ppm_user_x_not_found', ['name' => $input['moderator']]);
				$noResults = true;
			}
		}
		if ($input['type'])
		{
			$conditions['action'] = $input['type'];
		}

		$page = $noResults
			? ['items' => [], 'newerId' => 0, 'olderId' => 0]
			: $this->getLogRepo()->fetchActionPage($conditions, $before, $after, 50);

		$baseParams = array_filter($input, function ($v) { return $v !== ''; });

		$repo = $this->getLogRepo();

		return $this->view('fdjs\ProfilePostsModeration:Audit\Actions', 'fdjs_ppm_actions', [
			'actions' => $page['items'],
			'input' => $input,
			'errors' => $errors,
			'filterActive' => (bool) $baseParams,
			'baseParams' => $baseParams,
			'newerParams' => $page['newerId'] ? $baseParams + ['after' => $page['newerId']] : null,
			'olderParams' => $page['olderId'] ? $baseParams + ['before' => $page['olderId']] : null,
			'pendingDelete' => $repo->countPending('delete'),
			'pendingEdit' => $repo->countPending('edit')
		]);
	}

	// ---------------------------------------------------------------- helpers

	/**
	 * @return \fdjs\ProfilePostsModeration\Entity\Log
	 */
	protected function assertLogExists($id, $with = null)
	{
		return $this->assertRecordExists('fdjs\ProfilePostsModeration:Log', $id, $with);
	}

	/**
	 * @return \fdjs\ProfilePostsModeration\Repository\Log
	 */
	protected function getLogRepo()
	{
		return $this->repository('fdjs\ProfilePostsModeration:Log');
	}
}
