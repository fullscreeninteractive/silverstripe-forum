<?php

namespace FullscreenInteractive\SilverStripe\Forum\Tests\Extensions;

use FullscreenInteractive\SilverStripe\Forum\Form\ForumDeleteAccountForm;
use FullscreenInteractive\SilverStripe\Forum\Model\ForumThread;
use FullscreenInteractive\SilverStripe\Forum\Model\ForumThreadReadState;
use FullscreenInteractive\SilverStripe\Forum\Model\ForumThreadSubscription;
use FullscreenInteractive\SilverStripe\Forum\Model\Post;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumMemberProfile;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumMemberProfileController;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\Session;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

class ForumDeleteAccountTest extends SapphireTest
{
    protected static $fixture_file = [
        '../fixtures.yml',
    ];

    public function testCanDeleteForumAccount()
    {
        $this->assertTrue($this->objFromFixture(Member::class, 'test1')->canDeleteForumAccount());
        $this->assertFalse($this->objFromFixture(Member::class, 'admin')->canDeleteForumAccount());

        ForumMemberProfile::config()->set('allow_account_deletion', false);
        $this->assertFalse($this->objFromFixture(Member::class, 'test1')->canDeleteForumAccount());
    }

    public function testDeleteAccountKeepsPosts()
    {
        $member = $this->objFromFixture(Member::class, 'test2');
        $member->changePassword('Correct-Horse-Battery-1');
        $memberID = $member->ID;
        $postIDs = Post::get()->filter('AuthorID', $memberID)->column('ID');
        $this->assertNotEmpty($postIDs, 'Fixture member has posts');
        $this->assertTrue(ForumThreadSubscription::get()->filter('MemberID', $memberID)->exists());

        ForumThreadReadState::markRead($member, [$this->idFromFixture(ForumThread::class, 'Thread1')]);
        $this->logInAs($member);

        // Wrong password: nothing happens
        $this->submit(['Password' => 'wrong', 'ConfirmDelete' => 1]);
        $this->assertNotNull(Member::get()->byID($memberID));

        $this->submit(['Password' => 'Correct-Horse-Battery-1', 'ConfirmDelete' => 1]);

        $this->assertNull(Member::get()->byID($memberID), 'Member is deleted');
        $this->assertNull(Security::getCurrentUser(), 'Member is logged out');
        $this->assertFalse(ForumThreadSubscription::get()->filter('MemberID', $memberID)->exists());
        $this->assertFalse(ForumThreadReadState::get()->filter('MemberID', $memberID)->exists());
        $this->assertEquals(
            count($postIDs),
            Post::get()->filter('ID', $postIDs)->count(),
            'Posts are kept'
        );

        $post = Post::get()->byID($postIDs[0]);
        $this->assertEquals('Anonymous user', $post->Author()->Nickname());
    }

    private function submit(array $data): void
    {
        $profile = $this->objFromFixture(ForumMemberProfile::class, 'profile');
        $request = new HTTPRequest('POST', $profile->Link('DeleteAccountForm'));
        $request->setSession(new Session([]));
        $request->addHeader('Referer', $profile->Link('delete'));

        $controller = ForumMemberProfileController::create($profile);
        $controller->setRequest($request);
        $controller->pushCurrent();

        try {
            $form = ForumDeleteAccountForm::create($controller, 'DeleteAccountForm');
            $form->doDeleteAccount($data, $form);
        } finally {
            $controller->popCurrent();
        }
    }
}
