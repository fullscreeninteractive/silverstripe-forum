<?php

namespace FullscreenInteractive\SilverStripe\Forum\Model;

use Exception;
use Psr\Log\LoggerInterface;
use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;
use SilverStripe\Core\Injector\Injector;
use FullscreenInteractive\SilverStripe\Forum\Model\Post;
use FullscreenInteractive\SilverStripe\Forum\Email\ForumSubscriptionEmail;

/**
 * Forum Thread Subscription: Allows members to subscribe to this thread
 * and receive email notifications when these topics are replied to.
 */
class ForumThreadSubscription extends DataObject
{
    private static $table_name = 'ForumThreadSubscription';

    private static $db = [
        "LastSent" => "Datetime",
        "UnsubscribeKey" => "Varchar(64)",
    ];

    private static $indexes = [
        "UnsubscribeKey" => true,
    ];

    /**
     * Whether subscribers are emailed when an existing post in the thread is
     * edited. New replies always notify subscribers.
     *
     * @config
     */
    private static bool $notify_on_edit = true;

    private static $has_one = [
        "Thread" => ForumThread::class,
        "Member" => Member::class
    ];

    /**
     * Checks to see if a Member is already subscribed to this thread
     *
     * @param int $threadID The ID of the thread to check
     * @param int $memberID The ID of the member to check
     *
     * @return bool true if they are subscribed, false if they're not
     */
    public function isSubscribed($threadID, $memberID = null)
    {
        return self::get()->filter([
            'ThreadID' => $threadID,
            'MemberID' => $memberID
        ])->exists();
    }


    /**
     * Static method to notify all subscribers of a thread about a new post
     * Notifies everybody that has subscribed to this topic that a new post has been added.
     * To get emailed, people subscribed to this topic must have visited the forum
     * since the last time they received an email
     *
     * @param Post $post The post that has just been added
     */
    public static function notify(Post $post, bool $edited = false)
    {
        if ($edited && !static::config()->get('notify_on_edit')) {
            return;
        }

        // Get all subscriptions for this thread, excluding the post author
        $list = self::get()->filter([
            'ThreadID' => $post->ThreadID
        ])->exclude([
            'MemberID' => $post->AuthorID
        ]);

        if ($list) {
            foreach ($list as $obj) {
                $email = ForumSubscriptionEmail::create();
                $email->setSubscription($obj);
                $email->setPost($post);
                $email->setEdited($edited);

                try {
                    $email->send();
                } catch (Exception $e) {
                    Injector::inst()->get(LoggerInterface::class)->error($e->getMessage(), ['exception' => $e]);
                }
            }
        }
    }

    protected function onBeforeWrite()
    {
        parent::onBeforeWrite();

        if (!$this->UnsubscribeKey) {
            $this->UnsubscribeKey = bin2hex(random_bytes(32));
        }
    }

    /**
     * Absolute link which removes this subscription without the member
     * needing to be logged in (used in notification emails).
     */
    public function getUnsubscribeLink(): string
    {
        if (!$this->UnsubscribeKey) {
            $this->write();
        }

        $link = Controller::join_links(
            $this->Thread()->Forum()->Link('unsubscribe'),
            $this->ThreadID,
            '?key=' . urlencode($this->UnsubscribeKey)
        );

        return Director::absoluteURL($link);
    }
}
