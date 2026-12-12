<?php

namespace fdjs\ProfilePostsModeration;

class Listener
{
	const SESSION_KEY = 'fdjsPpmPending';
	const CACHE_TTL = 60; // saniye

	/**
	 * Pending entry counts for the staff bar badge.
	 * Cached in the session for 1 minute to avoid a query on every page
	 * (same approach as XenForo's approval queue counter).
	 *
	 * In templates: $xf.fdjsPpmPending.total / .delete / .edit
	 */
	public static function templaterGlobalData(\XF\App $app, array &$data, $reply = null)
	{
		$data['fdjsPpmPending'] = ['total' => 0, 'delete' => 0, 'edit' => 0];

		if (!($app instanceof \XF\Pub\App))
		{
			return;
		}

		$visitor = \XF::visitor();
		if (!$visitor->user_id || !$visitor->hasPermission('profilePost', 'fdjsPpmModerate'))
		{
			return;
		}

		try
		{
			$session = $app->session();
		}
		catch (\Throwable $e)
		{
			return;
		}

		$cached = $session->get(self::SESSION_KEY);
		if (is_array($cached) && isset($cached['time']) && $cached['time'] > \XF::$time - self::CACHE_TTL)
		{
			$data['fdjsPpmPending'] = $cached['counts'];
			return;
		}

		$rows = $app->db()->fetchPairs(
			"SELECT action, COUNT(*) FROM xf_fdjs_ppm_log WHERE action IN ('delete', 'edit') AND is_reviewed = 0 GROUP BY action"
		);

		$counts = [
			'delete' => isset($rows['delete']) ? (int) $rows['delete'] : 0,
			'edit' => isset($rows['edit']) ? (int) $rows['edit'] : 0
		];
		$counts['total'] = $counts['delete'] + $counts['edit'];

		$session->set(self::SESSION_KEY, ['counts' => $counts, 'time' => \XF::$time]);
		$data['fdjsPpmPending'] = $counts;
	}

	/**
	 * Refreshes the session cache when the audit page has just computed
	 * fresh counts, so the menu badge is correct as soon as the page loads.
	 */
	public static function storePendingCounts($delete, $edit)
	{
		try
		{
			$counts = ['delete' => (int) $delete, 'edit' => (int) $edit];
			$counts['total'] = $counts['delete'] + $counts['edit'];
			\XF::app()->session()->set(self::SESSION_KEY, ['counts' => $counts, 'time' => \XF::$time]);
		}
		catch (\Throwable $e)
		{
		}
	}

	public static function clearPendingCache()
	{
		try
		{
			$session = \XF::app()->session();
			$session->remove(self::SESSION_KEY);
		}
		catch (\Throwable $e)
		{
		}
	}
}
