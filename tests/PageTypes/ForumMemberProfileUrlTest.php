<?php

namespace FullscreenInteractive\SilverStripe\Forum\Tests\PageTypes;

use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumMemberProfile;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumMemberProfileController;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\Session;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Security\Member;

class ForumMemberProfileUrlTest extends SapphireTest
{
    protected static $fixture_file = [
        '../fixtures.yml',
    ];

    private function memberForSegment(?string $segment): ?Member
    {
        $profile = $this->objFromFixture(ForumMemberProfile::class, 'profile');
        $request = new HTTPRequest('GET', $profile->Link('show/' . $segment));
        $request->setSession(new Session([]));
        $request->setRouteParams(['Action' => 'show', 'ID' => $segment]);

        $controller = ForumMemberProfileController::create($profile);
        $controller->setRequest($request);

        return $controller->Member();
    }

    public function testProfileLinkUsesNickname()
    {
        $member = $this->objFromFixture(Member::class, 'test1');

        $this->assertStringEndsWith('/show/test1', $member->getMemberProfileLink());

        $member->Nickname = 'Jane Doe';
        $member->write();
        $this->assertStringEndsWith('/show/Jane%20Doe', $member->getMemberProfileLink());

        // Nicknames which can't be used in a URL segment fall back to the UUID
        $member->Nickname = 'a/b';
        $member->write();
        $this->assertStringEndsWith('/show/' . $member->UUID, $member->getMemberProfileLink());

        ForumMemberProfile::config()->set('friendly_urls', false);
        $member->Nickname = 'test1';
        $member->write();
        $this->assertStringEndsWith('/show/' . $member->UUID, $member->getMemberProfileLink());
    }

    public function testProfileLookup()
    {
        $test1 = $this->objFromFixture(Member::class, 'test1');
        $test2 = $this->objFromFixture(Member::class, 'test2');
        $test2->Nickname = 'Jane Doe';
        $test2->write();

        $this->logInAs($test1);

        $this->assertEquals($test2->ID, $this->memberForSegment('Jane%20Doe')?->ID, 'By nickname');
        $this->assertEquals($test2->ID, $this->memberForSegment($test2->UUID)?->ID, 'By UUID (older links)');
        $this->assertNull($this->memberForSegment('nobody'), 'Unknown members are not found');
        $this->assertEquals($test1->ID, $this->memberForSegment(null)?->ID, 'No ID shows your own profile');
    }
}
