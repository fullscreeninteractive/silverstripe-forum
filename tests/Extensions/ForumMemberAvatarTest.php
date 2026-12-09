<?php

namespace FullscreenInteractive\SilverStripe\Forum\Tests\Extensions;

use FullscreenInteractive\SilverStripe\Forum\PageTypes\Forum;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumHolder;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Security\Member;

class ForumMemberAvatarTest extends SapphireTest
{
    protected static $fixture_file = [
        '../fixtures.yml',
    ];

    public function testDefaultAvatarWhenGravatarsDisabled()
    {
        foreach (ForumHolder::get() as $holder) {
            $holder->AllowGravatars = false;
            $holder->write();
        }

        Forum::config()->set('default_avatar_url', 'https://example.com/default.png');
        $member = $this->objFromFixture(Member::class, 'test1');

        $this->assertEquals('https://example.com/default.png', $member->getFormattedAvatar());
    }

    public function testGravatarUrl()
    {
        $holder = $this->objFromFixture(ForumHolder::class, 'fh');
        $holder->AllowGravatars = true;
        $holder->GravatarType = 'identicon';
        $holder->write();

        Forum::config()->set('avatar_size', 120);
        $member = $this->objFromFixture(Member::class, 'test1');
        $member->Email = ' Test1@Example.com ';

        $this->assertEquals(
            'https://www.gravatar.com/avatar/' . md5('test1@example.com') . '?s=120&d=identicon',
            $member->getFormattedAvatar()
        );
    }
}
