<?php

namespace FullscreenInteractive\SilverStripe\Forum\Tests;

use FullscreenInteractive\SilverStripe\Forum\Model\Post;
use FullscreenInteractive\SilverStripe\Forum\Reports\ForumMonthlyPosts;
use FullscreenInteractive\SilverStripe\Forum\Reports\ForumTopPosters;
use FullscreenInteractive\SilverStripe\Forum\Reports\ForumReportMemberSignups;
use FullscreenInteractive\SilverStripe\Forum\Model\ForumThread;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\Forum;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Member;

class ForumReportTest extends SapphireTest
{
    protected static $fixture_file = [
        './tests/fixtures.yml',
    ];

    protected static $use_draft_site = true;

    public function testMemberSignupsReport()
    {
        $r = ForumReportMemberSignups::create();
        $before = $r->sourceRecords([]);

        // Create a new Member in current month
        $member = Member::create();
        $member->Email = 'testMemberSignupsReport';
        $member->write();

        // Ensure the signup count for current month has increased by one
        $this->assertEquals((int)$before->first()->Signups + 1, (int)$r->sourceRecords([])->first()->Signups);

        // Move our member to have signed up in April 2015 and check that month's signups
        $member->Created = '2015-04-01 12:00:00';
        $member->write();
        $this->assertEquals(1, $r->sourceRecords([])->find('Month', '2015 April')->Signups);

        // We should now be back to our original number of members in current month
        $this->assertEquals((int)$before->first()->Signups, (int)$r->sourceRecords([])->first()->Signups);
    }

    public function testMonthlyPostsReport()
    {
        $r = ForumMonthlyPosts::create();
        $before = $r->sourceRecords([]);

        // Create a new post in current month
        $post = Post::create();
        $post->AuthorID = $this->objFromFixture(Member::class, 'test2')->ID;
        $post->ThreadID = $this->objFromFixture(ForumThread::class, 'Thread2')->ID;
        $post->ForumID = $this->objFromFixture(Forum::class, 'forum5')->ID;
        $post->write();

        $firstMonth = $before->first();

        // Ensure the post count for current month has increased by one
        $this->assertEquals((int)$firstMonth->Posts + 1, (int)$r->sourceRecords([])->first()->Posts);

        // Move our post to April 2015 and ensure there are two posts (one is specified in fixture file)
        $post->Created = '2015-04-01 12:00:00';
        $post->write();
        $this->assertEquals(2, $r->sourceRecords([])->find('Month', '2015 April')->Posts);

        // We should now be back to our original number of posts in current month
        $this->assertEquals((int)$firstMonth->Posts, (int)$r->sourceRecords([])->first()->Posts);
    }

    public function testTopPostersReport()
    {
        DBDatetime::set_mock_now('2030-06-15 12:00:00');

        $thread = $this->objFromFixture(ForumThread::class, 'Thread2');
        $forum = $this->objFromFixture(Forum::class, 'forum5');
        $test1 = $this->objFromFixture(Member::class, 'test1');
        $test2 = $this->objFromFixture(Member::class, 'test2');
        $moderator = $this->objFromFixture(Member::class, 'moderator');

        $make = function (Member $author, string $created) use ($thread, $forum) {
            $post = Post::create([
                'AuthorID' => $author->ID,
                'ThreadID' => $thread->ID,
                'ForumID' => $forum->ID,
            ]);
            $post->write();
            $post->Created = $created;
            $post->write();
        };

        // May 2030: test2 x3, test1 x2, moderator x1
        foreach ([1, 2, 3] as $i) {
            $make($test2, "2030-05-0{$i} 10:00:00");
        }
        $make($test1, '2030-05-10 10:00:00');
        $make($test1, '2030-05-11 10:00:00');
        $make($moderator, '2030-05-12 10:00:00');

        // June 2030: moderator x2
        $make($moderator, '2030-06-01 10:00:00');
        $make($moderator, '2030-06-02 10:00:00');

        // Too old to be in a 2 month report
        $make($test1, '2030-03-01 10:00:00');

        $report = ForumTopPosters::create();
        $records = $report->sourceRecords(['Months' => 2, 'Limit' => 2]);

        $this->assertEquals(
            [
                ['2030 June', 1, 'Moderator', 2],
                ['2030 May', 1, 'test2', 3],
                ['2030 May', 2, 'test1', 2],
            ],
            array_map(
                fn ($row) => [$row->Month, $row->Rank, $row->Nickname, $row->Posts],
                $records->toArray()
            )
        );

        DBDatetime::clear_mock_now();
    }
}
