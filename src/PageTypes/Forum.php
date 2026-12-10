<?php

namespace FullscreenInteractive\SilverStripe\Forum\PageTypes;

use SilverStripe\ORM\DataList;
use Page;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldAddExistingAutocompleter;
use SilverStripe\Forms\GridField\GridFieldButtonRow;
use SilverStripe\Forms\GridField\GridFieldConfig;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Forms\GridField\GridFieldDeleteAction;
use SilverStripe\Forms\GridField\GridFieldPageCount;
use SilverStripe\Forms\GridField\GridFieldPaginator;
use SilverStripe\Forms\GridField\GridFieldSortableHeader;
use SilverStripe\Forms\GridField\GridFieldToolbarHeader;
use SilverStripe\Forms\OptionsetField;
use SilverStripe\Forms\TreeMultiselectField;
use FullscreenInteractive\SilverStripe\Forum\Model\ForumThread;
use FullscreenInteractive\SilverStripe\Forum\Model\ForumCategory;
use FullscreenInteractive\SilverStripe\Forum\Model\Post;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumHolder;
use SilverStripe\Forms\HeaderField;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\Model\List\PaginatedList;
use SilverStripe\Security\Group;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Security\Security;
use SilverStripe\View\Requirements;

class Forum extends Page
{
    private static $table_name = 'Forum';

    private static $allowed_children = 'none';

    private static $can_be_root = false;

    private static ?string $cms_icon_class = 'font-icon-p-post';

    /**
     * Enable this to automatically notify moderators when a message is posted
     * or edited on his forums.
     */
    private static $notify_moderators = false;

    /**
     * The default avatar URL to use if no avatar is set for a user.
     *
     * @var string
     */
    private static $default_avatar_url = "https://placehold.co/240";

    /**
     * Members younger than this many days have the number of new topics they
     * can start each hour limited (see
     * ForumMemberExtension::getNewTopicLimitPerHour()). Set to 0 to disable.
     *
     * @var int
     */
    private static $topic_rate_limit_days = 7;

    /**
     * The width (in pixels) used for uploaded avatars and Gravatar images.
     *
     * @var int
     */
    private static $avatar_size = 240;

    private static $db = [
        "Abstract" => "Text",
        "CanPostType" => "Enum('Inherit, Anyone, LoggedInUsers, OnlyTheseUsers, NoOne', 'Inherit')",
        "CanAttachFiles" => "Boolean",
    ];

    private static $has_one = [
        "Moderator" => Member::class,
        "Category" => ForumCategory::class
    ];

    private static $many_many = [
        'Moderators' => Member::class,
        'PosterGroups' => Group::class
    ];

    private static $defaults = [
        "ForumPosters" => "LoggedInUsers"
    ];

    /**
     * Number of posts to include in the thread view before pagination takes effect.
     *
     * @config
     */
    private static int $posts_per_page = 8;

    /**
     * When migrating from older versions of the forum it used post ID as the url token
     * as of forum 1.0 we now use ThreadID. If you want to enable 301 redirects from post to thread ID
     * set this to true
     *
     * @config
     */
    private static $redirect_post_urls_to_thread = false;

    /**
     * Check if the user can view the forum.
     */
    public function canView($member = null)
    {
        if (!$member) {
            $member = Security::getCurrentUser();
        }
        return (parent::canView($member) || $this->canModerate($member));
    }

    /**
     * Check if the user can post to the forum and edit his own posts.
     */
    public function canPost($member = null)
    {
        if (!$member) {
            $member = Security::getCurrentUser();
        }

        if ($this->CanPostType == "Inherit") {
            $holder = $this->getForumHolder();

            if ($holder) {
                return $holder->canPost($member);
            }

            return false;
        }

        if ($this->CanPostType == "NoOne") {
            return false;
        }

        if ($this->CanPostType == "Anyone" || $this->canEdit($member)) {
            return true;
        }

        if ($member) {
            if ($member->IsSuspended()) {
                return false;
            }
            if ($member->IsBanned()) {
                return false;
            }

            if ($this->CanPostType == "LoggedInUsers") {
                return true;
            }

            if ($groups = $this->PosterGroups()) {
                foreach ($groups as $group) {
                    if ($member->inGroup($group)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Check if user has access to moderator panel and can delete posts and threads.
     */
    public function canModerate($member = null)
    {
        if (!$member) {
            $member = Security::getCurrentUser();
        }

        if (!$member) {
            return false;
        }

        // Admins
        if (Permission::checkMember($member, 'ADMIN')) {
            return true;
        }

        // Moderators
        if ($member->isModeratingForum($this)) {
            return true;
        }

        return false;
    }

    /**
     * Can we attach files to topics/posts inside this forum?
     *
     * @return bool Set to TRUE if the user is allowed to, to FALSE if they're
     *              not
     */
    public function canAttach($member = null)
    {
        return $this->CanAttachFiles ? true : false;
    }


    /**
     * Check if we can and should show forums in categories
     */
    public function getShowInCategories()
    {
        $holder = $this->getForumHolder();

        if ($holder) {
            return $holder->getShowInCategories();
        }
    }

    /**
     * Returns a FieldList with which to create the CMS editing form
     *
     * @return FieldList The fields to be displayed in the CMS.
     */
    public function getCMSFields()
    {
        $self = $this;

        $this->beforeUpdateCMSFields(function ($fields) use ($self) {
            Requirements::javascript("fullscreeninteractive/silverstripe-forum:client/javascript/ForumAccess.js");
            Requirements::css("fullscreeninteractive/silverstripe-forum:client/css/Forum_CMS.css");

            $fields->addFieldsToTab("Root.Access", [
                HeaderField::create(_t('Forum.ACCESSPOST', 'Who can post to the forum?'), 2),
                OptionsetField::create("CanPostType", "", [
                    "Inherit" => "Inherit",
                    "Anyone" => _t('Forum.READANYONE', 'Anyone'),
                    "LoggedInUsers" => _t('Forum.READLOGGEDIN', 'Logged-in users'),
                    "OnlyTheseUsers" => _t('Forum.READLIST', 'Only these people (choose from list)'),
                    "NoOne" => _t('Forum.READNOONE', 'Nobody. Make Forum Read Only')
                ]),
                TreeMultiselectField::create("PosterGroups", _t('Forum.GROUPS', "Groups")),
                OptionsetField::create("CanAttachFiles", _t('Forum.ACCESSATTACH', 'Can users attach files?'), [
                    "1" => _t('Forum.YES', 'Yes'),
                    "0" => _t('Forum.NO', 'No')
                ])
            ]);


            $categories = ForumCategory::get()->map();

            $fields->addFieldToTab(
                "Root.Main",
                DropdownField::create('CategoryID', _t('Forum.FORUMCATEGORY', 'Forum Category'), $categories),
                'Content'
            );

            //GridField Config - only need to attach or detach Moderators with existing Member accounts.
            $moderatorsConfig = GridFieldConfig::create()
                ->addComponent(GridFieldButtonRow::create('before'))
                ->addComponent(GridFieldAddExistingAutocompleter::create('buttons-before-right'))
                ->addComponent(GridFieldToolbarHeader::create())
                ->addComponent(GridFieldSortableHeader::create())
                ->addComponent($columns = GridFieldDataColumns::create())
                ->addComponent(GridFieldDeleteAction::create(true))
                ->addComponent(GridFieldPageCount::create('toolbar-header-right'))
                ->addComponent(GridFieldPaginator::create());

            // Use GridField for Moderator management
            $moderators = GridField::create(
                'Moderators',
                _t('MODERATORS', 'Moderators for this forum'),
                $self->Moderators(),
                $moderatorsConfig
            );

            $columns->setDisplayFields([
                'Nickname' => 'Nickname',
                'FirstName' => 'First name',
                'Surname' => 'Surname',
                'Email' => 'Email',
                'LastVisited.Long' => 'Last Visit'
            ]);

            $fields->addFieldToTab('Root.Moderators', $moderators);
        });

        $fields = parent::getCMSFields();

        return $fields;
    }

    /**
     * Helper Method from the template includes. Uses $ForumHolder so in order for it work
     * it needs to be included on this page.
     */
    public function getForumHolder(): ?ForumHolder
    {
        $holder = $this->Parent();

        if ($holder instanceof ForumHolder) {
            return $holder;
        }

        return null;
    }

    /**
     * Get the latest posting of the forum. For performance the forum ID is stored on the
     * {@link Post} object as well as the {@link Forum} object
     *
     * @return Post
     */
    public function getLatestPost()
    {
        return Post::get()->filter([
            'ForumID' => $this->ID
        ])->sort([
            'ID' => 'DESC'
        ])->first();
    }

    /**
     * Get the number of total topics (threads) in this Forum
     *
     * @return int Returns the number of topics (threads)
     */
    public function getNumTopics()
    {
        $threadIDs = Post::get()->filter([
            'ForumID' => $this->ID,
            'Author.ForumStatus' => 'Normal',
        ])->columnUnique('ThreadID');

        return count($threadIDs);
    }

    /**
     * Get the number of total posts.
     */
    public function getNumPosts()
    {
        return Post::get()->filter([
            'ForumID' => $this->ID,
            'Author.ForumStatus' => 'Normal',
        ])->count();
    }


    /**
     * Get the number of distinct Authors.
     */
    public function getNumAuthors(): int
    {
        $authorIDs = Post::get()->filter([
            'ForumID' => $this->ID,
            'Author.ForumStatus' => 'Normal',
        ])->columnUnique('AuthorID');

        return count($authorIDs);
    }

    /**
     * After schema upgrades, ForumThread.LastPostDate can be null; recompute from posts
     * so topic ordering is correct before listing.
     */
    private function hydrateForumThreadsWithNullLastPostDate(): void
    {
        foreach (ForumThread::get()->filter(['ForumID' => $this->ID, 'LastPostDate' => null]) as $thread) {
            $thread->syncLastPostDate();
        }
    }

    /**
     * Threads in this forum with posts the member hasn't read.
     */
    public function getUnreadThreads(?Member $member = null): DataList
    {
        $member = $member ?: Security::getCurrentUser();

        if (!$member) {
            return ForumThread::get()->filter('ID', 0);
        }

        return ForumThread::get()
            ->filter([
                'ForumID' => $this->ID,
                'LastPostDate:GreaterThan' => $member->getForumReadBaseline(),
            ])
            ->where([
                'NOT EXISTS (SELECT 1 FROM "ForumThreadReadState" WHERE "ForumThreadReadState"."ThreadID" = "ForumThread"."ID"'
                . ' AND "ForumThreadReadState"."MemberID" = ?'
                . ' AND "ForumThreadReadState"."LastRead" >= "ForumThread"."LastPostDate")' => $member->ID,
            ]);
    }

    /**
     * Whether this forum has threads with posts the member hasn't read.
     */
    public function getHasUnread(?Member $member = null): bool
    {
        return $this->getUnreadThreads($member)->exists();
    }

    /**
     * Returns the Topics (the first Post of each Thread) for this Forum
     */
    public function getTopics(): ?PaginatedList
    {
        $this->hydrateForumThreadsWithNullLastPostDate();

        $threads = ForumThread::get()->filter([
            'ForumID' => $this->ID,
            'IsGlobalSticky' => 0,
            'IsSticky' => 0,
        ])->where(sprintf(
            '"ForumThread"."ID" IN (SELECT "ThreadID" FROM "Post" WHERE "ForumID" = %d)',
            (int) $this->ID
        ))->sort([
            'LastPostDate' => 'DESC',
            'ID' => 'DESC',
        ]);

        if (!$threads->exists()) {
            return null;
        }

        return PaginatedList::create($threads);
    }



    /*
     * Returns the Sticky Threads
     * @param bool $include_global Include Global Sticky Threads in the results (default: true)
     * @return DataList
     */
    public function getStickyTopics(bool $includeGlobalSticky = true)
    {
        // Get Threads that are sticky & in this forum
        $where = '("ForumThread"."ForumID" = ' . $this->ID . ' AND "ForumThread"."IsSticky" = 1)';
        // Get Threads that are globally sticky
        if ($includeGlobalSticky) {
            $where .= ' OR ("ForumThread"."IsGlobalSticky" = 1)';
        }

        foreach (ForumThread::get()->where($where)->filter(['LastPostDate' => null]) as $thread) {
            $thread->syncLastPostDate();
        }

        $threads = ForumThread::get()->where($where)->sort([
            'LastPostDate' => 'DESC',
            'ID' => 'DESC',
        ]);

        $res = new ArrayList();
        foreach ($threads as $thread) {
            $res->push($thread);
        }

        return $res;
    }
}
