<?php

namespace fdjs\ProfilePostsModeration\Cron;

class Prune
{
	public static function run()
	{
		$options = \XF::options();
		if ((int) $options->fdjsPpmRetentionDays <= 0 && empty($options->fdjsPpmPurgeIps))
		{
			return;
		}

		\XF::app()->jobManager()->enqueueUnique(
			'fdjsPpmPrune',
			'fdjs\ProfilePostsModeration:Prune',
			[],
			false
		);
	}
}
