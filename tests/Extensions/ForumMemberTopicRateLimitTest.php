<?php

namespace FullscreenInteractive\SilverStripe\Forum\Tests\Extensions;

use FullscreenInteractive\SilverStripe\Forum\Form\PostMessageForm;
use FullscreenInteractive\SilverStripe\Forum\Model\ForumThread;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\Forum;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumController;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\Session;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Member;

class ForumMemberTopicRateLimitTest extends SapphireTest
{
    protected static $fixture_file = [
        '../fixtures.yml',
    ];

    protected function tearDown(): void
    {
        DBDatetime::clear_mock_now();
        parent::tearDown();
    }

    private function createMember(string $created): Member
    {
        DBDatetime::set_mock_now($created);
        $member = Member::create(['Email' => uniqid() . '@example.com', 'Nickname' => uniqid()]);
        $member->write();

        return $member;
    }

    private function startThread(Member $member, string $when): void
    {
        DBDatetime::set_mock_now($when);
        $thread = ForumThread::create([
            'Title' => 'Topic',
            'AuthorID' => $member->ID,
            'ForumID' => $this->idFromFixture(Forum::class, 'general'),
        ]);
        $thread->write();
    }

    public function testLimitGrowsWithAccountAge()
    {
        $member = $this->createMember('2030-01-01 09:00:00');

        DBDatetime::set_mock_now('2030-01-01 10:00:00');
        $this->assertEquals(1, $member->getNewTopicLimitPerHour());

        DBDatetime::set_mock_now('2030-01-03 10:00:00');
        $this->assertEquals(3, $member->getNewTopicLimitPerHour());

        DBDatetime::set_mock_now('2030-01-08 10:00:00');
        $this->assertNull($member->getNewTopicLimitPerHour(), 'No limit after topic_rate_limit_days');

        Forum::config()->set('topic_rate_limit_days', 0);
        DBDatetime::set_mock_now('2030-01-01 10:00:00');
        $this->assertNull($member->getNewTopicLimitPerHour(), 'Limit can be disabled');
    }

    public function testModeratorsAndAdminsAreNotLimited()
    {
        DBDatetime::set_mock_now('2030-01-01 10:00:00');
        $admin = $this->objFromFixture(Member::class, 'admin');
        $admin->Created = '2030-01-01 09:00:00';
        $admin->write();
        $this->assertNull($admin->getNewTopicLimitPerHour());

        $moderator = $this->objFromFixture(Member::class, 'moderator');
        $moderator->Created = '2030-01-01 09:00:00';
        $moderator->write();
        $this->assertNull($moderator->getNewTopicLimitPerHour());
    }

    public function testHasReachedNewTopicLimit()
    {
        $member = $this->createMember('2030-01-01 09:00:00');

        $this->startThread($member, '2030-01-01 10:00:00');

        DBDatetime::set_mock_now('2030-01-01 10:30:00');
        $this->assertTrue($member->hasReachedNewTopicLimit());

        DBDatetime::set_mock_now('2030-01-01 11:01:00');
        $this->assertFalse($member->hasReachedNewTopicLimit(), 'Limit resets after an hour');
    }

    public function testPostFormRejectsNewTopicOverLimit()
    {
        $member = $this->createMember('2030-01-01 09:00:00');
        $this->startThread($member, '2030-01-01 10:00:00');
        DBDatetime::set_mock_now('2030-01-01 10:30:00');
        $this->logInAs($member);

        $forum = $this->objFromFixture(Forum::class, 'general');
        $request = new HTTPRequest('POST', $forum->Link('PostMessageForm'));
        $request->setSession(new Session([]));
        $request->addHeader('Referer', $forum->Link('starttopic'));
        $controller = ForumController::create($forum);
        $controller->setRequest($request);
        $controller->pushCurrent();

        try {
            $before = ForumThread::get()->filter('AuthorID', $member->ID)->count();
            $form = PostMessageForm::create($controller, 'PostMessageForm');
            $data = ['Title' => 'Second topic', 'Content' => 'Buy now'];
            $form->doPostMessageForm($data, $form);

            $this->assertEquals($before, ForumThread::get()->filter('AuthorID', $member->ID)->count());
            $this->assertStringContainsString(
                'limited number of topics',
                $form->getSessionValidationResult()?->getMessages()[0]['message'] ?? ''
            );
        } finally {
            $controller->popCurrent();
        }
    }
}
