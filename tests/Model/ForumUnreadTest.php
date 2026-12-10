<?php

namespace FullscreenInteractive\SilverStripe\Forum\Tests\Model;

use FullscreenInteractive\SilverStripe\Forum\Model\ForumThread;
use FullscreenInteractive\SilverStripe\Forum\Model\ForumThreadReadState;
use FullscreenInteractive\SilverStripe\Forum\Model\Post;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\Forum;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumController;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumHolder;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumHolderController;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\Session;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Member;
use SilverStripe\Security\SecurityToken;

class ForumUnreadTest extends SapphireTest
{
    protected static $fixture_file = [
        '../fixtures.yml',
    ];

    private Member $reader;

    private Forum $forum;

    protected function setUp(): void
    {
        parent::setUp();

        DBDatetime::set_mock_now('2030-01-01 09:00:00');
        $this->reader = Member::create(['Email' => 'reader@example.com', 'Nickname' => 'reader']);
        $this->reader->write();

        $this->forum = $this->objFromFixture(Forum::class, 'general');

        // Publish so the forum and its threads are viewable from the live site
        $this->objFromFixture(ForumHolder::class, 'fh')->publishRecursive();
        $this->forum->publishRecursive();

        SecurityToken::disable();
    }

    protected function tearDown(): void
    {
        DBDatetime::clear_mock_now();
        parent::tearDown();
    }

    private function newThread(string $when): ForumThread
    {
        DBDatetime::set_mock_now($when);
        $thread = ForumThread::create(['Title' => 'New', 'ForumID' => $this->forum->ID]);
        $thread->write();
        $this->reply($thread, $when);

        return ForumThread::get()->byID($thread->ID);
    }

    private function reply(ForumThread $thread, string $when): void
    {
        DBDatetime::set_mock_now($when);
        Post::create([
            'ThreadID' => $thread->ID,
            'ForumID' => $this->forum->ID,
            'AuthorID' => $this->idFromFixture(Member::class, 'test1'),
            'Content' => 'Hello',
        ])->write();
    }

    public function testThreadUnreadState()
    {
        $thread = $this->newThread('2030-01-02 10:00:00');

        $this->assertTrue($thread->getIsUnread($this->reader));
        $this->logOut();
        $this->assertFalse($thread->getIsUnread(), 'Visitors never see unread threads');

        DBDatetime::set_mock_now('2030-01-02 11:00:00');
        ForumThreadReadState::markRead($this->reader, [$thread->ID]);
        $this->assertFalse($thread->getIsUnread($this->reader));

        $this->reply($thread, '2030-01-02 12:00:00');
        $thread = ForumThread::get()->byID($thread->ID);
        $this->assertTrue($thread->getIsUnread($this->reader), 'New replies make it unread again');

        // Threads whose last post is from before the member joined aren't unread
        $older = $this->objFromFixture(ForumThread::class, 'Thread1');
        $older->LastPostDate = '2029-12-01 00:00:00';
        $older->write();
        $this->assertFalse($older->getIsUnread($this->reader));
    }

    public function testForumHasUnreadAndMarkRead()
    {
        $thread = $this->newThread('2030-01-02 10:00:00');
        $this->assertTrue($this->forum->getHasUnread($this->reader));
        $this->assertEquals([$thread->ID], $this->forum->getUnreadThreads($this->reader)->column('ID'));

        $this->logInAs($this->reader);
        DBDatetime::set_mock_now('2030-01-02 11:00:00');
        $controller = ForumController::create($this->forum);
        $this->runAction($controller, $this->forum->Link('markread'), fn () => $controller->markread());

        $this->assertFalse($this->forum->getHasUnread($this->reader));
    }

    public function testViewingThreadMarksItRead()
    {
        $thread = $this->newThread('2030-01-02 10:00:00');
        $this->logInAs($this->reader);
        DBDatetime::set_mock_now('2030-01-02 11:00:00');

        $controller = ForumController::create($this->forum);
        $this->runAction(
            $controller,
            $this->forum->Link('show/' . $thread->ID),
            fn () => $controller->show(),
            ['Action' => 'show', 'ID' => $thread->ID]
        );

        $this->assertFalse($thread->getIsUnread($this->reader));
    }

    public function testMarkAllForumsRead()
    {
        $this->newThread('2030-01-02 10:00:00');
        $this->assertTrue($this->forum->getHasUnread($this->reader));

        $this->logInAs($this->reader);
        DBDatetime::set_mock_now('2030-01-02 11:00:00');
        $holder = $this->objFromFixture(ForumHolder::class, 'fh');
        $controller = ForumHolderController::create($holder);
        $this->runAction($controller, $holder->Link('markallread'), fn () => $controller->markallread());

        $this->reader = Member::get()->byID($this->reader->ID);
        $this->assertFalse($this->forum->getHasUnread($this->reader));

        // Later posts are unread again
        $this->newThread('2030-01-02 12:00:00');
        $this->assertTrue($this->forum->getHasUnread($this->reader));
    }

    private function runAction($controller, string $url, callable $action, array $params = [])
    {
        $request = new HTTPRequest('GET', $url);
        $request->setSession(new Session([]));
        $request->setRouteParams($params);
        $controller->setRequest($request);
        $controller->pushCurrent();

        try {
            return $action();
        } finally {
            $controller->popCurrent();
        }
    }
}
