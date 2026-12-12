<?php

namespace fdjs\ProfilePostsModeration\XF\Entity;

use fdjs\ProfilePostsModeration\Tracker;

class ProfilePostComment extends XFCP_ProfilePostComment
{
	/** @var array|null */
	protected $fdjsPpmPendingEdit = null;

	public function canEdit(&$error = null)
	{
		if (!parent::canEdit($error))
		{
			return false;
		}

		return Tracker::canEditMore('profile_post_comment', $this->profile_post_comment_id, $this->user_id, $error);
	}

	public function fdjsPpmLogData()
	{
		$profilePost = $this->ProfilePost;

		return [
			'content_type' => 'profile_post_comment',
			'content_id' => $this->profile_post_comment_id,
			'profile_post_id' => $this->profile_post_id,
			'profile_user_id' => $profilePost ? $profilePost->profile_user_id : 0,
			'user_id' => $this->user_id,
			'username' => $this->username,
			'content_date' => $this->comment_date
		];
	}

	protected function _preSave()
	{
		parent::_preSave();

		$this->fdjsPpmPendingEdit = Tracker::beforeSave(
			$this, 'profile_post_comment', $this->profile_post_comment_id, $this->user_id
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
