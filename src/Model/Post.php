<?php

namespace FullscreenInteractive\SilverStripe\Forum\Model;

use FullscreenInteractive\SilverStripe\Forum\Interfaces\PostContentParserInterface;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\Forum;
use FullscreenInteractive\SilverStripe\Forum\Parsers\MarkdownParser;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Security\SecurityToken;
use SilverStripe\Control\Director;
use SilverStripe\Control\Controller;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\Security\Security;

class Post extends DataObject
{
    private ?int $previousThreadIDForLastPostSync = null;

    private static string $table_name = 'Post';

    private static string $singular_name = 'Post';

    private static string $plural_name = 'Posts';

    private static string $description = 'A post in a forum thread';

    /**
     * @config
     */
    private static string $post_content_parser = MarkdownParser::class;

    /**
     * Record the IP address of the poster when a post is created. The address
     * is only shown to forum moderators and admins.
     *
     * @config
     */
    private static bool $log_ip_address = true;

    private static array $db = [
        "Content" => "Text",
        "Status" => "Enum('Awaiting, Moderated, Rejected, Archived', 'Moderated')",
        "IPAddress" => "Varchar(45)",
    ];

    private static array $casting = [
        "Updated" => "Datetime",
        "RSSContent" => "HTMLText",
        "RSSAuthor" => "Varchar",
        "Content" => "HTMLText"
    ];

    private static array $has_one = [
        "Author" => Member::class,
        "Thread" => ForumThread::class,
        "Forum" => Forum::class
    ];

    private static array $has_many = [
        "Attachments" => PostAttachment::class
    ];

    private static array $cascade_deletes = [
        "Attachments"
    ];

    private static array $summary_fields = [
        "Content.LimitWordCount" => "Summary",
        "Created" => "Created",
        "Status" => "Status",
        "Thread.Title" => "Thread",
        "Forum.Title" => "Forum"
    ];

    /**
     * IP address of the current request, if there is one.
     */
    protected function getRequestIPAddress(): ?string
    {
        $controller = Controller::curr();
        $request = $controller ? $controller->getRequest() : null;
        $ip = $request ? $request->getIP() : null;

        return $ip ? substr($ip, 0, 45) : null;
    }

    /**
     * The poster's IP address, or null if the current member can't moderate
     * this post's thread.
     */
    public function getVisibleIPAddress(): ?string
    {
        if (!$this->IPAddress || !$this->Thread()->canModerate()) {
            return null;
        }

        return $this->IPAddress;
    }

    public function getCMSFields()
    {
        $fields = parent::getCMSFields();

        if ($ipField = $fields->dataFieldByName('IPAddress')) {
            $fields->replaceField('IPAddress', $ipField->performReadonlyTransformation());
        }

        return $fields;
    }

    /**
     * Check if user can see the post
     */
    public function canView($member = null)
    {
        if (!$member) {
            $member = Security::getCurrentUser();
        }

        if ($this->Author()->ForumStatus != 'Normal') {
            if (!$member || $this->AuthorID != $member->ID || $member->ForumStatus != 'Ghost') {
                return false;
            }
        }

        return $this->Thread()->canView($member);
    }

    /**
     * Check if user can edit the post (only if it's his own, or he's an admin user)
     */
    public function canEdit($member = null)
    {
        if (!$member) {
            $member = Security::getCurrentUser();
        }

        if ($member) {
            // Admins can always edit, regardless of thread/post ownership
            if (Permission::checkMember($member, 'ADMIN')) {
                return true;
            }

            // Otherwise check for thread permissions and ownership
            if ($this->Thread()->canPost($member) && $member->ID == $this->AuthorID) {
                return true;
            }
        }

        return false;
    }

    /**
     * Follow edit permissions for this, but additionally allow moderation even
     * if the thread is marked as readonly.
     */
    public function canDelete($member = null)
    {
        if (!$member) {
            $member = Security::getCurrentUser();
        }

        if ($this->canEdit($member)) {
            return true;
        }

        return $this->Thread()->canModerate($member);
    }

    /**
     * Check if user can add new posts - hook up into canPost.
     */
    public function canCreate($member = null, $context = [])
    {
        if (!$member) {
            $member = Security::getCurrentUser();
        }

        return $this->Thread()->canPost($member);
    }

    /**
     * Returns the absolute url rather then relative. Used in Post RSS Feed.s
     */
    public function AbsoluteLink(): string
    {
        return Director::absoluteURL($this->Link());
    }

    /**
     * Return the title of the post. Because we don't have to have the title
     * on individual posts check with the thread title
     */
    public function getTitle()
    {
        return ($this->isFirstPost())
            ? $this->Thread()->dbObject('Title')
            : DBField::create_field('Text', sprintf(_t('Post.RESPONSE', "Re: %s", 'Post Subject Prefix'), $this->Thread()->Title));
    }

    /**
     * Return the last edited date, if it's different from created
     */
    public function getUpdated()
    {
        if ($this->LastEdited != $this->Created) {
            return $this->LastEdited;
        }

        return null;
    }


    /**
     * Is this post the first post in the thread. Check if their is a post with an ID less
     * than the one of this post in the same thread
     *
     * @return bool
     */
    public function isFirstPost()
    {
        if (empty($this->ThreadID) || empty($this->ID)) {
            return false;
        }

        return Post::get()->filter([
            'ThreadID' => $this->ThreadID,
            'Created:LessThan' => $this->Created
        ])->count() == 0;
    }

    /**
     * URL to edit this post, or null if the current member cannot edit it.
     */
    public function EditURL(): ?string
    {
        if (!$this->canEdit()) {
            return null;
        }

        return Controller::join_links($this->Link('edit'), $this->ID);
    }

    /**
     * URL (including a CSRF token) to delete this post, or null if the
     * current member cannot delete it.
     */
    public function DeleteURL(): ?string
    {
        if (!$this->canDelete()) {
            return null;
        }

        $url = Controller::join_links($this->Link('deletePost'), $this->ID);

        return SecurityToken::inst()->addToUrl($url);
    }

    /**
     * URL to the reply form. Permission checking is handled on the actual URL.
     */
    public function ReplyURL(): string
    {
        return $this->Link('reply');
    }

    /**
     * URL to this post within its thread.
     */
    public function ShowURL(): string
    {
        return $this->Link('show');
    }

    /**
     * URL to mark this post as spam, or null if the current member cannot.
     */
    public function MarkAsSpamURL(): ?string
    {
        if (!$this->canModerateOthersPost()) {
            return null;
        }

        return $this->getModerationURL('markasspam', $this->ID);
    }

    /**
     * URL to ban the author of this post, or null if the current member cannot.
     */
    public function BanURL(): ?string
    {
        if (!$this->canModerateOthersPost()) {
            return null;
        }

        return $this->getModerationURL('ban', $this->AuthorID);
    }

    /**
     * URL to ghost the author of this post, or null if the current member
     * cannot. Moderators and admins can't be ghosted.
     */
    public function GhostURL(): ?string
    {
        $member = Security::getCurrentUser();

        if ($member && $member->ID === $this->AuthorID) {
            return null;
        }

        $author = $this->Author();

        if ($author->isModeratingForum($this->Forum()) || Permission::checkMember($author, 'ADMIN')) {
            return null;
        }

        return $this->getModerationURL('ghost', $this->AuthorID);
    }

    /**
     * URL (including a CSRF token) for a moderation action on the forum, or
     * null if the current member cannot moderate this thread.
     */
    public function getModerationURL(string $action, int|string $id): ?string
    {
        if (!$this->Thread()->canModerate()) {
            return null;
        }

        $link = Controller::join_links($this->Forum()->Link($action), $id);

        return SecurityToken::inst()->addToUrl($link);
    }

    /**
     * Whether there is a logged in member and this post isn't theirs.
     */
    protected function canModerateOthersPost(): bool
    {
        $member = Security::getCurrentUser();

        return $member && $member->ID !== $this->AuthorID;
    }

    /**
     * Render an action link using the Includes/ForumPostLink template.
     *
     * Templates should prefer building the markup themselves using the
     * *URL() methods (e.g {@link EditURL()}); the *Link() methods are kept for
     * backwards compatibility.
     */
    protected function renderActionLink(?string $url, string $class, string $label, $rel = null): ?DBHTMLText
    {
        if (!$url) {
            return null;
        }

        return $this->customise([
            'ActionURL' => $url,
            'ActionClass' => $class,
            'ActionLabel' => $label,
            'ActionRel' => $rel,
        ])->renderWith('Includes/ForumPostLink');
    }

    /**
     * Return a link to edit this post.
     */
    public function EditLink(): ?DBHTMLText
    {
        return $this->renderActionLink($this->EditURL(), 'editPostLink', _t('Post.EDIT', 'Edit'));
    }

    /**
     * Return a link to delete this post.
     *
     * If the member is an admin of this forum, (ADMIN permissions
     * or a moderator) then they can delete the post.
     */
    public function DeleteLink(): ?DBHTMLText
    {
        $class = 'deleteLink' . ($this->isFirstPost() ? ' firstPost' : '');

        return $this->renderActionLink($this->DeleteURL(), $class, _t('Post.DELETE', 'Delete'));
    }

    /**
     * Return a link to the reply form. Permission checking is handled on the actual URL
     * and not on this function.
     */
    public function ReplyLink(): DBHTMLText
    {
        return $this->renderActionLink($this->ReplyURL(), 'replyLink', _t('Post.REPLYLINK', 'Post Reply'));
    }

    /**
     * Return a link to the post view.
     */
    public function ShowLink(): DBHTMLText
    {
        return $this->renderActionLink($this->ShowURL(), 'showLink', _t('Post.SHOWLINK', 'Show Thread'));
    }

    public function MarkAsSpamLink(): ?DBHTMLText
    {
        $class = 'markAsSpamLink' . ($this->isFirstPost() ? ' firstPost' : '');

        return $this->renderActionLink(
            $this->MarkAsSpamURL(),
            $class,
            _t('Post.MARKASSPAM', 'Mark as Spam'),
            $this->ID
        );
    }

    public function BanLink(): ?DBHTMLText
    {
        return $this->renderActionLink($this->BanURL(), 'banLink', _t('Post.BANUSER', 'Ban User'), $this->AuthorID);
    }

    public function GhostLink(): ?DBHTMLText
    {
        return $this->renderActionLink(
            $this->GhostURL(),
            'ghostLink',
            _t('Post.GHOSTUSER', 'Ghost User'),
            $this->AuthorID
        );
    }

    /**
     * @deprecated Use getModerationURL() and build the markup in a template.
     */
    public function getModerationLink(string $action, string $id, string $label, string $class): ?DBHTMLText
    {
        return $this->renderActionLink($this->getModerationURL($action, $id), $class, $label, $id);
    }

    /**
     * Return the parsed content and the information for the RSS feed
     */
    public function getRSSContent()
    {
        return $this->renderWith('Includes/Post_rss');
    }


    public function getRSSAuthor()
    {
        $author = $this->Author();

        return $author->Nickname();
    }


    public function getParsedContent()
    {
        $parserClass = self::config()->get('post_content_parser');

        if (!$parserClass) {
            return $this->Content;
        }

        $parser = Injector::inst()->get($parserClass);

        if (!$parser instanceof PostContentParserInterface) {
            return $this->Content;
        }

        return $parser->parse($this->Content);
    }

    /**
     * Return a link to show this post
     */
    public function Link($action = "show")
    {
        // only include the forum thread ID in the URL if we're showing the thread either
        // by showing the posts or replying therwise we only need to pass a single ID.
        $includeThreadID = ($action == "show" || $action == "reply") ? true : false;
        $link = $this->Thread()->Link($action, $includeThreadID);

        $count = Post::get()->filter([
            'ThreadID' => $this->ThreadID,
            'Status' => 'Moderated',
            'ID:LessThan' => $this->ID
        ])->count();

        $postsPerPage = $this->Forum()->config()->get('posts_per_page');
        $start = ($count >= $postsPerPage) ? floor($count / $postsPerPage) * $postsPerPage : 0;

        $pos = ($start == 0 ? '' : "?start=$start") . ($count == 0 ? '' : "#post{$this->ID}");

        return ($action == "show") ? $link . $pos : $link;
    }

    protected function onBeforeWrite()
    {
        if (!$this->isInDB() && !$this->IPAddress && static::config()->get('log_ip_address')) {
            $this->IPAddress = $this->getRequestIPAddress();
        }

        if ($this->isInDB() && $this->isChanged('ThreadID')) {
            $changed = $this->getChangedFields(['ThreadID']);
            if (isset($changed['ThreadID']['before'])) {
                $this->previousThreadIDForLastPostSync = (int) $changed['ThreadID']['before'];
            }
        }
        parent::onBeforeWrite();
    }

    protected function onAfterWrite()
    {
        parent::onAfterWrite();

        if ($this->previousThreadIDForLastPostSync > 0
            && $this->previousThreadIDForLastPostSync !== (int) $this->ThreadID
        ) {
            ForumThread::get()->byID($this->previousThreadIDForLastPostSync)?->syncLastPostDate();
            $this->previousThreadIDForLastPostSync = null;
        }

        if ($this->ThreadID) {
            $this->Thread()?->syncLastPostDate();
        }
    }

    protected function onAfterDelete()
    {
        $threadID = (int) $this->ThreadID;
        parent::onAfterDelete();

        if ($threadID) {
            ForumThread::get()->byID($threadID)?->syncLastPostDate();
        }
    }
}
