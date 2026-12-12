<?php

namespace fdjs\ProfilePostsModeration\XF\Entity;

class Warning extends XFCP_Warning
{
	protected function _postSave()
	{
		parent::_postSave();

		if (!$this->isInsert())
		{
			return;
		}

		$sessionLogId = 0;

		try
		{
			$session = \XF::app()->session();
		}
		catch (\Throwable $e)
		{
			$session = null;
		}

		if ($session)
		{
			$data = $session->get('fdjsPpmWarnLog');
			if (is_array($data) && !empty($data['log_id']))
			{
				// Valid for 1 hour after "Warn" was clicked on the audit page.
				if (!empty($data['time']) && $data['time'] >= \XF::$time - 3600)
				{
					$sessionLogId = (int) $data['log_id'];
				}
				$session->remove('fdjsPpmWarnLog');
			}
		}

		/** @var \fdjs\ProfilePostsModeration\Repository\Log $repo */
		$repo = \XF::repository('fdjs\ProfilePostsModeration:Log');
		$repo->markWarnedFromWarning($this, $sessionLogId);

		\fdjs\ProfilePostsModeration\Listener::clearPendingCache();
	}
}
