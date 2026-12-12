<?php

namespace fdjs\ProfilePostsModeration\Job;

use XF\Job\AbstractJob;

/**
 * 1) Deletes audit entries and moderator actions older than the retention
 *    period, in small batches.
 * 2) If "Purge IP addresses" is enabled, clears stored IP addresses
 *    by primary-key ranges (no table scan).
 *
 * Each batch is short; the job resumes where it left off when time runs out.
 */
class Prune extends AbstractJob
{
	const BATCH = 500;
	const IP_REGISTRY_KEY = 'fdjsPpmIpPurgePos';

	protected $defaultData = [
		'stage' => 'logs',
		'deleted' => 0
	];

	public function run($maxRunTime)
	{
		$start = microtime(true);
		$options = \XF::options();

		/** @var \fdjs\ProfilePostsModeration\Repository\Log $repo */
		$repo = $this->app->repository('fdjs\ProfilePostsModeration:Log');

		$days = (int) $options->fdjsPpmRetentionDays;
		$cutoff = \XF::$time - $days * 86400;

		if ($this->data['stage'] === 'logs')
		{
			if ($days > 0)
			{
				do
				{
					$affected = $repo->pruneBatch($cutoff, self::BATCH);
					$this->data['deleted'] += $affected;
					if (microtime(true) - $start >= $maxRunTime && $affected >= self::BATCH)
					{
						return $this->resume();
					}
				}
				while ($affected >= self::BATCH);
			}
			$this->data['stage'] = 'actions';
		}

		if ($this->data['stage'] === 'actions')
		{
			if ($days > 0)
			{
				do
				{
					$affected = $repo->pruneActionBatch($cutoff, self::BATCH);
					if (microtime(true) - $start >= $maxRunTime && $affected >= self::BATCH)
					{
						return $this->resume();
					}
				}
				while ($affected >= self::BATCH);
			}
			$this->data['stage'] = 'ips';
		}

		if ($this->data['stage'] === 'ips' && !empty($options->fdjsPpmPurgeIps))
		{
			$registry = $this->app->registry();
			$pos = (int) $registry->get(self::IP_REGISTRY_KEY);
			$maxId = (int) $this->app->db()->fetchOne('SELECT MAX(log_id) FROM xf_fdjs_ppm_log');

			// If logging continues (IP logging on), new rows are cleared on the next run.
			while ($pos <= $maxId && $maxId > 0)
			{
				$next = $repo->purgeIpRange($pos);
				$pos = $next ?: $maxId + 1;
				$registry->set(self::IP_REGISTRY_KEY, $pos);

				if ($next && microtime(true) - $start >= $maxRunTime)
				{
					return $this->resume();
				}
			}
		}

		return $this->complete();
	}

	public function getStatusMessage()
	{
		return \XF::phrase('fdjs_ppm_pruning_logs') . ' (' . \XF::language()->numberFormat($this->data['deleted']) . ')';
	}

	public function canCancel()
	{
		return true;
	}

	public function canTriggerByChoice()
	{
		return false;
	}
}
