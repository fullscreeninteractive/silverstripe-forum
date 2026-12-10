<?php

namespace FullscreenInteractive\SilverStripe\Forum\Tests;

use FullscreenInteractive\SilverStripe\Forum\PageTypes\Forum;
use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\Session;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\Security\Member;
use SilverStripe\Security\SecurityToken;
use SilverStripe\Versioned\Versioned;
use FullscreenInteractive\SilverStripe\Forum\Model\Post;

class PostTest extends FunctionalTest
{
    protected static $fixture_file = [
        '../fixtures.yml',
    ];

    protected static $use_draft_site = true;

    protected function setUp(): void
    {
        parent::setUp();
        Versioned::set_draft_site_secured(false);
    }

    public function testPermissions()
    {
        $member1 = $this->objFromFixture(Member::class, 'test1');
        $member2 = $this->objFromFixture(Member::class, 'test2');
        $moderator = $this->objFromFixture(Member::class, 'moderator');
        $admin = $this->objFromFixture(Member::class, 'admin');

        $postMember2 = $this->objFromFixture(Post::class, 'Post18');

        // read only thread post
        $this->logInAs($member1);
        $postReadonly = $this->objFromFixture(Post::class, 'ReadonlyThreadPost');
        $this->assertFalse($postReadonly->canEdit()); // Even though it's user's own
        $this->assertTrue($postReadonly->canView());
        $this->assertFalse($postReadonly->canCreate());
        $this->assertFalse($postReadonly->canDelete());

        // normal thread. They can post to these
        $this->logInAs($member1);
        $this->assertFalse($postMember2->canEdit()); // Not user's post
        $this->assertTrue($postMember2->canView());
        $this->assertTrue($postMember2->canCreate());
        $this->assertFalse($postMember2->canDelete());

        // Check the user has full rights on his own post
        $this->logInAs($member2);
        $this->assertTrue($postMember2->canEdit()); // User's post
        $this->assertTrue($postMember2->canView());
        $this->assertTrue($postMember2->canCreate());
        $this->assertTrue($postMember2->canDelete());

        // Moderator can delete posts, even if he doesn't own them
        $this->logInAs($moderator);
        $this->assertFalse($postMember2->canEdit());
        $this->assertTrue($postMember2->canView());
        $this->assertTrue($postMember2->canCreate());
        $this->assertTrue($postMember2->canDelete());

        // Admins should have full rights, even if they're not moderators or own the post
        $this->logInAs($admin);
        $this->assertTrue($postMember2->canEdit());
        $this->assertTrue($postMember2->canView());
        $this->assertTrue($postMember2->canCreate());
        $this->assertTrue($postMember2->canDelete());
    }

    public function testCanViewGhostedPostAsAnonymous()
    {
        $post = $this->objFromFixture(Post::class, 'Post18');
        $author = $post->Author();
        $author->ForumStatus = 'Ghost';
        $author->write();

        $this->logOut();
        $this->assertFalse($post->canView());

        // The ghosted author can still see their own post
        $this->assertTrue($post->canView($author));
    }

    public function testIPAddressIsLoggedOnCreate()
    {
        $request = new HTTPRequest('POST', 'forum/reply');
        $request->setIP('203.0.113.5');
        $request->setSession(new Session([]));
        $controller = Controller::create();
        $controller->setRequest($request);
        $controller->pushCurrent();

        try {
            $existing = $this->objFromFixture(Post::class, 'Post1');
            $post = Post::create([
                'ThreadID' => $existing->ThreadID,
                'ForumID' => $existing->ForumID,
                'AuthorID' => $existing->AuthorID,
                'Content' => 'Hello',
            ]);
            $post->write();
            $this->assertEquals('203.0.113.5', $post->IPAddress);

            // Editing later from another address keeps the original
            $request->setIP('198.51.100.1');
            $post->Content = 'Edited';
            $post->write();
            $this->assertEquals('203.0.113.5', $post->IPAddress);

            Post::config()->set('log_ip_address', false);
            $other = Post::create(['ThreadID' => $existing->ThreadID, 'Content' => 'No IP']);
            $other->write();
            $this->assertEmpty($other->IPAddress);
        } finally {
            $controller->popCurrent();
        }
    }

    public function testVisibleIPAddressOnlyForModerators()
    {
        $post = $this->objFromFixture(Post::class, 'Post1');
        $post->IPAddress = '203.0.113.5';
        $post->write();

        $this->logOut();
        $this->assertNull($post->getVisibleIPAddress());

        $this->logInAs($this->objFromFixture(Member::class, 'test2'));
        $this->assertNull($post->getVisibleIPAddress());
        $this->assertStringNotContainsString('203.0.113.5', (string) $post->renderWith('Includes/SinglePost'));

        $this->logInAs($this->objFromFixture(Member::class, 'moderator'));
        $this->assertEquals('203.0.113.5', $post->getVisibleIPAddress());
        $this->assertStringContainsString('203.0.113.5', (string) $post->renderWith('Includes/SinglePost'));
    }

    public function testGetTitle()
    {
        $post = $this->objFromFixture(Post::class, 'Post1');
        $reply = $this->objFromFixture(Post::class, 'Post2');

        $this->assertEquals($post->Title, "Test Thread");
        $this->assertEquals($reply->Title, "Re: Test Thread");

        $first = $this->objFromFixture(Post::class, 'Post3');
        $this->assertEquals($first->Title, 'Another Test Thread');
    }

    public function testIssFirstPost()
    {
        $first = $this->objFromFixture(Post::class, 'Post1');
        $this->assertTrue($first->isFirstPost());

        $notFirst = $this->objFromFixture(Post::class, 'Post2');
        $this->assertFalse($notFirst->isFirstPost());
    }

    public function testReplyLink()
    {
        $post = $this->objFromFixture(Post::class, 'Post1');
        $this->assertStringContainsString(
            (string) $post->Thread()->URLSegment . '/reply/' . $post->ThreadID,
            $post->ReplyLink()
        );
    }

    public function testShowLink()
    {
        $post = $this->objFromFixture(Post::class, 'Post1');
        Forum::config()->set('posts_per_page', 8);

        // test for show link on first page
        $this->assertStringContainsString(
            (string) $post->Thread()->URLSegment . '/show/' . $post->ThreadID,
            $post->ShowLink()
        );

        // test for link that should be last post on the first page
        $eighthPost = $this->objFromFixture(Post::class, 'Post9');
        $this->assertStringContainsString(
            (string) $eighthPost->Thread()->URLSegment . '/show/' . $eighthPost->ThreadID . '#post' . $eighthPost->ID,
            (string) $eighthPost->ShowLink()
        );

        // test for a show link on a subpage
        $lastPost = $this->objFromFixture(Post::class, 'Post10');
        $this->assertStringContainsString(
            (string) $lastPost->Thread()->URLSegment . '/show/' . $lastPost->ThreadID . '?start=8#post' . $lastPost->ID,
            $lastPost->ShowLink()
        );

        // this is the last post on page 2
        $lastPost = $this->objFromFixture(Post::class, 'Post17');
        $this->assertStringContainsString(
            (string) $lastPost->Thread()->URLSegment
                . '/show/' . $lastPost->ThreadID . '?start=8#post' . $lastPost->ID,
            $lastPost->ShowLink()
        );

        // test for a show link on the last subpage
        $lastPost = $this->objFromFixture(Post::class, 'Post18');
        $this->assertStringContainsString(
            (string) $lastPost->Thread()->URLSegment
                . '/show/' . $lastPost->ThreadID . '?start=16#post' . $lastPost->ID,
            $lastPost->ShowLink()
        );
    }

    public function testActionURLs()
    {
        $post = $this->objFromFixture(Post::class, 'Post1');

        $this->logOut();
        $this->assertNull($post->EditURL());
        $this->assertNull($post->DeleteURL());
        $this->assertNull($post->MarkAsSpamURL());
        $this->assertNull($post->BanURL());
        $this->assertNull($post->GhostURL());
        $this->assertStringContainsString('/reply/' . $post->ThreadID, $post->ReplyURL());
        $this->assertStringContainsString('/show/' . $post->ThreadID, $post->ShowURL());

        $this->logInAs($this->objFromFixture(Member::class, 'test1'));
        $this->assertStringEndsWith('/edit/' . $post->ID, $post->EditURL());

        $this->logInAs($this->objFromFixture(Member::class, 'moderator'));
        $this->assertStringContainsString('/deletePost/' . $post->ID, $post->DeleteURL());
        $this->assertStringContainsString('/markasspam/' . $post->ID, $post->MarkAsSpamURL());
        $this->assertStringContainsString('/ban/' . $post->AuthorID, $post->BanURL());
        $this->assertStringContainsString('/ghost/' . $post->AuthorID, $post->GhostURL());
    }

    public function testSinglePostTemplateRendersActionLinks()
    {
        $post = $this->objFromFixture(Post::class, 'Post1');
        $this->logInAs($this->objFromFixture(Member::class, 'moderator'));

        $html = (string) $post->renderWith('Includes/SinglePost');

        $this->assertStringContainsString('class="deleteLink firstPost"', $html);
        $this->assertStringContainsString('class="markAsSpamLink firstPost" rel="' . $post->ID . '"', $html);
        $this->assertStringContainsString('class="banLink" rel="' . $post->AuthorID . '"', $html);
        $this->assertStringContainsString('/deletePost/' . $post->ID, $html);
    }

    public function testEditLink()
    {
        $post = $this->objFromFixture(Post::class, 'Post1');

        // should be false since we're not logged in.
        $this->logOut();

        $this->assertNull($post->EditLink());

        // logged in as the member. Should be able to edit it
        $member = $this->objFromFixture(Member::class, 'test1');
        $this->logInAs($member);

        $this->assertStringContainsString(
            $post->Thread()->URLSegment . '/edit/' . $post->ID,
            (string) $post->EditLink()
        );

        // log in as another member who is not
        $this->logOut();

        $memberOther = $this->objFromFixture(Member::class, 'test2');
        $this->logInAs($memberOther);

        $this->assertNull($post->EditLink());
    }

    public function testDeleteLink()
    {
        $post = $this->objFromFixture(Post::class, 'Post1');

        //enable token
        SecurityToken::enable();

        // should be false since we're not logged in.
        $this->logOut();

        $this->assertNull($post->EditLink());
        $this->assertNull($post->DeleteLink());

        // logged in as the moderator. Should be able to delete the post.
        $member = $this->objFromFixture(Member::class, 'moderator');
        $this->logInAs($member);

        $deleteLink = $post->DeleteLink();

        $this->assertStringContainsString(
            $post->Thread()->URLSegment . '/deletePost/' . $post->ID,
            (string) $deleteLink
        );

        // because this is the first post test for the class which is used in javascript
        $this->assertStringContainsString("class=\"deleteLink firstPost\"", (string) $deleteLink);

        $this->logOut();

        // log in as another member who is not in a position to delete this post
        $member = $this->objFromFixture(Member::class, 'test2');
        $this->logInAs($member);

        $this->assertNull($post->DeleteLink());

        // log in as someone who can moderate this post (and therefore delete it)
        $member = $this->objFromFixture(Member::class, 'moderator');
        $this->logInAs($member);

        $deleteLink = (string)  $post->DeleteLink();

        //check for the existance of a CSRF token
        $this->assertStringContainsString("SecurityID=", $deleteLink);

        // should be able to edit post since they're moderators
        $this->assertStringContainsString(
            $post->Thread()->URLSegment . '/deletePost/' . $post->ID,
            (string) $post->DeleteLink()
        );

        // test that a 2nd post doesn't have the first post ID hook
        $memberOthersPost = $this->objFromFixture(Post::class, 'Post2');

        $this->assertFalse(strstr($memberOthersPost->DeleteLink(), "firstPost"));
    }

    public function testMarkAsSpamLink()
    {
        $post = $this->objFromFixture(Post::class, 'Post1');

        SecurityToken::enable();

        // should be false since we're not logged in.
        $this->logOut();

        $this->assertNull($post->EditLink());
        $this->assertNull($post->MarkAsSpamLink());

        // logged in as the moderator. Should be able to mark the post as spam.
        $member = $this->objFromFixture(Member::class, 'moderator');
        $this->logInAs($member);

        $this->assertStringContainsString(
            $post->Thread()->URLSegment . '/markasspam/' . $post->ID,
            (string) $post->MarkAsSpamLink()
        );

        // because this is the first post test for the class which is used in javascript
        $this->assertStringContainsString(
            "class=\"markAsSpamLink firstPost\"",
            (string) $post->MarkAsSpamLink()
        );

        $this->logOut();

        // log in as another member who is not in a position to mark post as spam this post
        $member = $this->objFromFixture(Member::class, 'test2');
        $this->logInAs($member);

        $this->assertNull($post->MarkAsSpamLink());

        // log in as someone who can moderate this post (and therefore mark as spam)
        $member = $this->objFromFixture(Member::class, 'moderator');
        $this->logInAs($member);


        //check for the existance of a CSRF token
        $this->assertStringContainsString("SecurityID=", (string) $post->MarkAsSpamLink());

        // should be able to edit post since they're moderators
        $this->assertStringContainsString(
            $post->Thread()->URLSegment . '/markasspam/' . $post->ID,
            (string) $post->MarkAsSpamLink()
        );

        // test that a 2nd post doesn't have the first post ID hook
        $memberOthersPost = $this->objFromFixture(Post::class, 'Post2');

        $this->assertFalse(strstr($memberOthersPost->MarkAsSpamLink(), "firstPost"));
    }

    public function testBanAndGhostLink()
    {
        $post = $this->objFromFixture(Post::class, 'Post1');

        // should be false since we're not logged in.
        $this->logOut();

        $this->assertNull($post->EditLink());
        $this->assertNull($post->BanLink());
        $this->assertNull($post->GhostLink());

        // logged in as the moderator. Should be able to mark the post as spam.
        $member = $this->objFromFixture(Member::class, 'moderator');
        $this->logInAs($member);

        $forum = $post->Thread()->Forum();
        $this->assertStringContainsString($forum->URLSegment . '/ban/' . $post->AuthorID, (string) $post->BanLink());
        $this->assertStringContainsString(
            $forum->URLSegment . '/ghost/' . $post->AuthorID,
            (string) $post->GhostLink()
        );

        $this->logOut();

        // log in as another member who is not in a position to mark post as spam this post
        $member = $this->objFromFixture(Member::class, 'test2');
        $this->logInAs($member);

        $this->assertNull($post->BanLink());
        $this->assertNull($post->GhostLink());
    }

    public function testGhostLinkNotShownForModeratorOrAdminAuthor(): void
    {
        $postByModerator = $this->objFromFixture(Post::class, 'PostByForumModerator');
        $postByAdmin = $this->objFromFixture(Post::class, 'PostByAdmin');
        $admin = $this->objFromFixture(Member::class, 'admin');
        $moderator = $this->objFromFixture(Member::class, 'moderator');

        $this->logInAs($admin);
        $this->assertNull(
            $postByModerator->GhostLink(),
            'Ghost link must not target a user who moderates this forum'
        );

        $this->logInAs($moderator);
        $this->assertNull(
            $postByAdmin->GhostLink(),
            'Ghost link must not target a CMS administrator'
        );
    }

    public function testGetUpdated()
    {
        $post = new Post();
        $post->Content = "Original Content";
        $post->write();

        $this->assertNull($post->Updated);
        sleep(2);
        $post->Content = "Some Content Now";
        $post->write();

        $this->assertNotNull($post->Updated);
    }

    public function testRSSContent()
    {
        $post = $this->objFromFixture(Post::class, 'Post1');
        $rssContent = $post->getRSSContent();

        $this->assertNotNull($rssContent);
        $value = $rssContent->getValue();
        $this->assertStringContainsString('This is my first post', $value);
        $this->assertStringContainsString('Test Thread', $value);
    }

    public function testRSSAuthor()
    {
        $post = $this->objFromFixture(Post::class, 'Post1');
        $this->assertEquals('test1', $post->getRSSAuthor());

        $post3 = $this->objFromFixture(Post::class, 'Post3');
        $this->assertEquals('test2', $post3->getRSSAuthor());
    }
}
