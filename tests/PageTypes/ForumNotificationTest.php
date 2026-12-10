<?php

namespace FullscreenInteractive\SilverStripe\Forum\Tests\PageTypes;

use FullscreenInteractive\SilverStripe\Forum\Model\ForumThread;
use FullscreenInteractive\SilverStripe\Forum\Model\ForumThreadSubscription;
use FullscreenInteractive\SilverStripe\Forum\Model\Post;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\Forum;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumHolder;
use FullscreenInteractive\SilverStripe\Forum\Form\PostMessageForm;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumController;
use SilverStripe\Control\Email\Email;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\Security\Member;

class ForumNotificationTest extends FunctionalTest
{
    protected static $fixture_file = [
        '../fixtures.yml',
    ];

    protected static $use_draft_site = true;

    protected function setUp(): void
    {
        parent::setUp();

        Email::config()->set('admin_email', 'admin@example.com');

        foreach (ForumHolder::get() as $holder) {
            $holder->publishRecursive();
        }

        foreach (Forum::get() as $forum) {
            $forum->publishRecursive();
        }
    }

    public function testUnsubscribeWithKeyDoesNotNeedLogin()
    {
        $forum = $this->objFromFixture(Forum::class, 'general');
        $subscription = $this->objFromFixture(ForumThreadSubscription::class, 'Subscription2');
        $this->assertNotEmpty($subscription->UnsubscribeKey);

        $this->logOut();

        $response = $this->get($forum->Link('unsubscribe/' . $subscription->ThreadID) . '?key=wrong');
        $this->assertEquals(404, $response->getStatusCode());
        $this->assertNotNull(ForumThreadSubscription::get()->byID($subscription->ID));

        $this->autoFollowRedirection = false;
        $response = $this->get(
            $forum->Link('unsubscribe/' . $subscription->ThreadID) . '?key=' . $subscription->UnsubscribeKey
        );
        $this->assertEquals(302, $response->getStatusCode());
        $this->assertNull(ForumThreadSubscription::get()->byID($subscription->ID));
    }

    public function testEditByAdminKeepsAuthorAndSendsEditNotification()
    {
        $forum = $this->objFromFixture(Forum::class, 'general');
        $thread = $this->objFromFixture(ForumThread::class, 'Thread1');
        $post = $this->objFromFixture(Post::class, 'Post1');
        $originalAuthorID = $post->AuthorID;
        $admin = $this->objFromFixture(Member::class, 'admin');
        $subscriber = $this->objFromFixture(Member::class, 'test2');

        $this->logInAs($admin);

        $request = new HTTPRequest('POST', $forum->Link('PostMessageForm'));
        $request->setSession($this->session());
        $controller = ForumController::create($forum);
        $controller->setRequest($request);
        $controller->pushCurrent();

        try {
            $form = PostMessageForm::create($controller, 'PostMessageForm');
            $form->setPost($post);
            $data = [
                'Title' => $thread->Title,
                'Content' => 'Edited by an admin',
                'ThreadID' => $thread->ID,
                'ID' => $post->ID,
            ];
            $form->loadDataFrom($data);
            $form->doPostMessageForm($data, $form);
        } finally {
            $controller->popCurrent();
        }

        $post = Post::get()->byID($post->ID);
        $this->assertSame('Edited by an admin', $post->Content);
        $this->assertEquals($originalAuthorID, $post->AuthorID, 'Editing does not change the author');

        $this->assertNotNull(
            $this->findEmail($subscriber->Email, null, 'Post edited in ' . $thread->Title),
            'Subscribers get the edit notification'
        );
        $this->assertNull(
            $this->findEmail($subscriber->Email, null, 'New reply for ' . $thread->Title),
            'Subscribers do not get a new reply notification for an edit'
        );
    }
}
