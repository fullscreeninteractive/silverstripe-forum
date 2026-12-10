<?php

namespace FullscreenInteractive\SilverStripe\Forum\Tests\PageTypes;

use FullscreenInteractive\SilverStripe\Forum\Form\ForumRegistrationForm;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumHolder;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumHolderController;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumMemberProfile;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumMemberProfileController;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\Session;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

/**
 * Login / lost password links and the registration form handler.
 */
class ForumAccountLinksTest extends SapphireTest
{
    protected static $fixture_file = [
        '../fixtures.yml',
    ];

    public function testLoginLinkUsesSecurityLoginUrlWithBackURL()
    {
        $holder = $this->objFromFixture(ForumHolder::class, 'fh');

        Security::config()->set('login_url', 'en/Security/login');

        $link = $holder->getLoginLink();

        $this->assertStringStartsWith(Security::login_url(), $link);
        $this->assertStringContainsString('BackURL=' . urlencode($holder->Link()), $link);

        $controller = ForumHolderController::create($holder);
        $request = new HTTPRequest('GET', $holder->Link('login'));
        $request->setSession(new Session([]));
        $controller->setRequest($request);

        $response = $controller->login();
        $this->assertStringContainsString('en/Security/login', $response->getHeader('Location'));
        $this->assertStringContainsString('BackURL=', $response->getHeader('Location'));
    }

    public function testLostPasswordLink()
    {
        $holder = $this->objFromFixture(ForumHolder::class, 'fh');
        Security::config()->set('lost_password_url', 'fr/Security/lostpassword');

        $this->assertEquals(Security::lost_password_url(), $holder->getLostPasswordLink());

        $this->logOut();
        $html = (string) $holder->renderWith('Includes/ForumLogin');
        $this->assertStringContainsString('href="' . Security::lost_password_url() . '"', $html);
        $this->assertStringNotContainsString('href="Security/lostpassword"', $html);
    }

    public function testForumHolderResolvesOnHolderAndProfilePages()
    {
        $holder = $this->objFromFixture(ForumHolder::class, 'fh');
        $this->assertEquals($holder->ID, $holder->getForumHolder()->ID);

        $profile = $this->objFromFixture(ForumMemberProfile::class, 'profile');
        $this->assertInstanceOf(ForumHolder::class, $profile->getForumHolder());
    }

    public function testRegistration()
    {
        $profile = $this->objFromFixture(ForumMemberProfile::class, 'profile');
        $controller = $this->createProfileController($profile);

        try {
            $form = $controller->RegistrationForm();
            $data = [
                'Nickname' => 'newbie',
                'Email' => 'newbie@example.com',
                'Password' => 'Correct-Horse-Battery-1',
            ];
            $form->loadDataFrom($data);
            $response = $form->doRegister($data, $form);

            $member = Member::get()->filter('Email', 'newbie@example.com')->first();
            $this->assertNotNull($member, 'Member is created');
            $this->assertTrue($member->inGroup(ForumHolder::getMemberGroup()), 'Member joins the forum group');
            $this->assertEquals($member->ID, Security::getCurrentUser()?->ID, 'Member is logged in');
            $this->assertEquals(302, $response->getStatusCode());

            // A duplicate nickname is rejected with a message
            $this->logOut();
            $controller->popCurrent();
            $controller = $this->createProfileController($profile);
            $form = $controller->RegistrationForm();
            $dupe = ['Nickname' => 'NEWBIE', 'Email' => 'other@example.com', 'Password' => 'x'];
            $form->loadDataFrom($dupe);
            $form->doRegister($dupe, $form);

            $this->assertFalse(Member::get()->filter('Email', 'other@example.com')->exists());
            $this->assertStringContainsString(
                'nickname already exists',
                $form->getSessionValidationResult()?->getMessages()[0]['message'] ?? ''
            );
        } finally {
            $controller->popCurrent();
        }
    }

    private function createProfileController(ForumMemberProfile $profile): ForumMemberProfileController
    {
        $request = new HTTPRequest('POST', $profile->Link('RegistrationForm'));
        $request->setSession(new Session([]));
        $request->addHeader('Referer', $profile->Link('register'));

        $controller = ForumMemberProfileController::create($profile);
        $controller->setRequest($request);
        $controller->pushCurrent();

        return $controller;
    }
}
