<?php

namespace fdjs\ProfilePostsModeration\XF\Entity;

use fdjs\ProfilePostsModeration\Tracker;

class ProfilePost extends XFCP_ProfilePost
{
	/** @var array|null */
	protected $fdjsPpmPendingEdit = null;

	public function canEdit(&$error = null)
	{
		if (!parent::canEdit($error))
		{
			return false;
		}

		return Tracker::canEditMore('profile_post', $this->profile_post_id, $this->user_id, $error);
	}

	public function fdjsPpmLogData()
	{
		return [
			'content_type' => 'profile_post',
			'content_id' => $this->profile_post_id,
			'profile_post_id' => $this->profile_post_id,
			'profile_user_id' => $this->profile_user_id,
			'user_id' => $this->user_id,
			'username' => $this->username,
			'content_date' => $this->post_date
		];
	}

	protected function _preSave()
	{
		parent::_preSave();

		$this->fdjsPpmPendingEdit = Tracker::beforeSave(
			$this, 'profile_post', $this->profile_post_id, $this->user_id
		);
	}

	protected function _postSave()
	{
		parent::_postSave();

		Tracker::afterSave($this, $this->fdjsPpmPendingEdit);
		$this->fdjsPpmPendingEdit = null;
	}

	protected function _postDelete()
	{
		parent::_postDelete();

		Tracker::afterDelete($this);
	}
}
