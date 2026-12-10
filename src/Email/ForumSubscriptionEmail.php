<?php

namespace FullscreenInteractive\SilverStripe\Forum\Email;

use Exception;
use SilverStripe\Control\Email\Email;
use FullscreenInteractive\SilverStripe\Forum\Model\ForumThreadSubscription;
use FullscreenInteractive\SilverStripe\Forum\Model\Post;

class ForumSubscriptionEmail extends Email
{
    private static string $from = '';

    private Post $post;

    private ForumThreadSubscription $subscription;

    private bool $edited = false;

    /**
     * Mark this notification as being about an edited post rather than a new
     * reply. Edits use a different subject and template.
     */
    public function setEdited(bool $edited): static
    {
        $this->edited = $edited;

        return $this;
    }

    public function setSubscription(ForumThreadSubscription $subscription)
    {
        $this->subscription = $subscription;

        return $this;
    }

    public function setPost(Post $post)
    {
        $this->post = $post;

        return $this;
    }


    public function send(): void
    {
        $from = self::config()->get('from');

        if (!$from) {
            $from = Email::config()->get('admin_email');
        }

        if (!$this->post || !$this->subscription) {
            throw new Exception('Post and subscription are required');
        }

        $this->setFrom($from);

        if (!Email::is_valid_address($this->subscription->Member()->Email)) {
            throw new Exception('Invalid email address: ' . $this->subscription->Member()->Email);
        }

        $this->setTo($this->subscription->Member()->Email);
        if ($this->edited) {
            $this->setSubject(_t('Post.EDITEDREPLY', 'Post edited in {title}', [
                'title' => $this->post->Thread()->Title,
            ]));
            $this->setHTMLTemplate('email/ForumMember_TopicEditNotification');
        } else {
            $this->setSubject(_t('Post.NEWREPLY', 'New reply for {title}', [
                'title' => $this->post->Title,
            ]));
            $this->setHTMLTemplate('email/ForumMember_TopicNotification');
        }

        $this->setData($this->post);
        $this->addData('Nickname', $this->subscription->Member()->Nickname);
        $this->addData('UnsubscribeLink', $this->subscription->getUnsubscribeLink());

        parent::send();
    }
}
