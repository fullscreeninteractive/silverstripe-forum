<?php

namespace FullscreenInteractive\SilverStripe\Forum\Tests\Form;

use FullscreenInteractive\SilverStripe\Forum\Form\PostMessageForm;
use FullscreenInteractive\SilverStripe\Forum\Model\ForumThread;
use FullscreenInteractive\SilverStripe\Forum\Model\Post;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\Forum;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumController;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\Session;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Security\Member;

class PostMessageFormPreviewTest extends SapphireTest
{
    protected static $fixture_file = [
        '../fixtures.yml',
    ];

    private ?ForumController $controller = null;

    protected function tearDown(): void
    {
        $this->controller?->popCurrent();
        parent::tearDown();
    }

    private function createController(Forum $forum, Session $session): ForumController
    {
        $this->controller?->popCurrent();

        $request = new HTTPRequest('POST', $forum->Link('reply'));
        $request->setSession($session);
        $request->addHeader('Referer', $forum->Link('reply'));

        $this->controller = ForumController::create($forum);
        $this->controller->setRequest($request);
        $this->controller->pushCurrent();

        return $this->controller;
    }

    public function testPreviewShowsRenderedContentWithoutSaving()
    {
        $this->logInAs($this->objFromFixture(Member::class, 'test1'));
        $forum = $this->objFromFixture(Forum::class, 'general');
        $thread = $this->objFromFixture(ForumThread::class, 'Thread1');
        $session = new Session([]);
        $postCount = Post::get()->count();

        $controller = $this->createController($forum, $session);
        $form = PostMessageForm::create($controller, 'PostMessageForm');
        $data = [
            'Content' => 'Some **bold** text',
            'ThreadID' => $thread->ID,
        ];
        $response = $form->doPreviewPost($data, $form);

        $this->assertEquals(302, $response->getStatusCode());
        $this->assertEquals($postCount, Post::get()->count(), 'Preview does not save a post');

        // The redirected request shows the preview and keeps the draft
        $controller = $this->createController($forum, $session);
        $form = PostMessageForm::create($controller, 'PostMessageForm');
        $form->setThread($thread);

        $preview = $form->Fields()->fieldByName('PostPreview');
        $this->assertNotNull($preview);
        $this->assertStringContainsString('<strong>bold</strong>', (string) $preview->getContent());
        $this->assertEquals('Some **bold** text', $form->Fields()->dataFieldByName('Content')->dataValue());

        // The preview is only shown once
        $controller = $this->createController($forum, $session);
        $form = PostMessageForm::create($controller, 'PostMessageForm');
        $this->assertNull($form->Fields()->fieldByName('PostPreview'));
    }

    public function testPreviewWhenEditingKeepsDraftContent()
    {
        $this->logInAs($this->objFromFixture(Member::class, 'test1'));
        $forum = $this->objFromFixture(Forum::class, 'general');
        $post = $this->objFromFixture(Post::class, 'Post1');
        $session = new Session([]);

        $controller = $this->createController($forum, $session);
        $form = PostMessageForm::create($controller, 'PostMessageForm');
        $data = ['Content' => 'Draft edit', 'ThreadID' => $post->ThreadID, 'ID' => $post->ID];
        $form->doPreviewPost($data, $form);

        $controller = $this->createController($forum, $session);
        $form = PostMessageForm::create($controller, 'PostMessageForm');
        $form->setPost($post);

        $this->assertEquals('Draft edit', $form->Fields()->dataFieldByName('Content')->dataValue());
        $this->assertNotEquals('Draft edit', Post::get()->byID($post->ID)->Content, 'Post is not changed');
    }
}
