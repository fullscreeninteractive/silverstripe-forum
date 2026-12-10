<?php

namespace FullscreenInteractive\SilverStripe\Forum\Extensions;

use FullscreenInteractive\SilverStripe\Forum\Model\ForumThread;
use FullscreenInteractive\SilverStripe\Forum\Model\ForumThreadSubscription;
use FullscreenInteractive\SilverStripe\Forum\Model\ForumThreadReadState;
use FullscreenInteractive\SilverStripe\Forum\Model\Post;
use SilverStripe\Core\Extension;
use SilverStripe\Assets\Image;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\Forum;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumHolder;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumMemberProfile;
use SilverStripe\Control\Email\Email;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\CheckboxSetField;
use SilverStripe\Forms\CompositeField;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\TextField;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\EmailField;
use SilverStripe\Forms\FieldGroup;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\FileField;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldConfig_RecordViewer;
use SilverStripe\Forms\PasswordField;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\Forms\TextareaField;
use SilverStripe\Forms\Validation\RequiredFieldsValidator;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Security\Security;

class ForumMemberExtension extends Extension
{
    private static $db =  [
        'UUID' => 'Varchar(36)',
        'ForumReadAllBefore' => 'Datetime',
        'FirstNamePublic' => 'Boolean',
        'SurnamePublic' => 'Boolean',
        'EmailPublic' => 'Boolean',
        'ForumRank' => 'Varchar',
        'Nickname' => 'Varchar(200)',
        'LastViewed' => 'Datetime',
        'Signature' => 'Text',
        'ForumStatus' => 'Enum("Normal, Banned, Ghost", "Normal")',
        'SuspendedUntil' => 'Date'
    ];

    private static $has_one = [
        'Avatar' => Image::class
    ];

    private static $has_many = [
        'ForumPosts' => Post::class
    ];

    private static $owns = [
        'Avatar'
    ];

    private static $cascade_deletes = [
        'Avatar'
    ];

    private static $belongs_many_many = [
        'ModeratedForums' => Forum::class
    ];

    private static $defaults = [
        'ForumRank' => 'Community Member'
    ];

    private static $indexes = [
        'Nickname' => true,
        'UUID' => true
    ];

    private static $field_labels = [
        'SuspendedUntil' => "Suspend this member from writing on forums until the specified date"
    ];


    public function onBeforeWrite()
    {
        if (!$this->owner->UUID) {
            $uuid = uniqid();
            $check = Member::get()->filter('UUID', $uuid)->exists();

            while ($check) {
                $uuid = uniqid();
                $check = Member::get()->filter('UUID', $uuid)->exists();
            }

            $this->owner->UUID = $uuid;
        }
    }


    public function ForumRank()
    {
        $moderatedForums = $this->owner->ModeratedForums();

        if ($moderatedForums && $moderatedForums->Count() > 0) {
            return _t('MODERATOR', 'Forum Moderator');
        } else {
            return $this->owner->getField('ForumRank');
        }
    }


    public function FirstNamePublic()
    {
        return $this->owner->FirstNamePublic || Permission::check('ADMIN');
    }


    public function SurnamePublic()
    {
        return $this->owner->SurnamePublic || Permission::check('ADMIN');
    }


    public function EmailPublic()
    {
        return $this->owner->EmailPublic || Permission::check('ADMIN');
    }



    public function getMemberProfileLink(): string
    {
        $page = ForumMemberProfile::get()->first();

        if (!$page) {
            return '';
        }

        if ($this->owner->IsSuspended() || $this->owner->IsBanned() || $this->owner->IsGhost()) {
            return '';
        }

        return $page->Link('show/' . $this->getProfileURLSegment());
    }

    /**
     * The identifier used in this member's profile URL: their nickname when
     * ForumMemberProfile.friendly_urls is on and the nickname is URL safe,
     * otherwise their UUID.
     */
    public function getProfileURLSegment(): string
    {
        $owner = $this->getOwner();
        $nickname = trim((string) $owner->Nickname);

        if (ForumMemberProfile::config()->get('friendly_urls')
            && $nickname !== ''
            && !str_contains($nickname, '/')
            && !str_contains($nickname, '\\')
        ) {
            return rawurlencode($nickname);
        }

        return (string) $owner->UUID;
    }


    public function NumPosts()
    {
        return $this->owner->ForumPosts()->Count();
    }


    /**
     * Checks if the current user is a moderator of the given forum by looking
     * in the moderator ID list.
     */
    /**
     * How many new topics this member may start per hour, or null if they are
     * not limited.
     *
     * Members whose account is younger than ForumMember.topic_rate_limit_days
     * may start (account age in days + 1) topics per hour, so a brand new
     * account can start 1 topic an hour, a day-old account 2, and so on.
     * Admins and forum moderators are never limited. Replies are not limited.
     */
    public function getNewTopicLimitPerHour(): ?int
    {
        $owner = $this->getOwner();
        $days = (int) Forum::config()->get('topic_rate_limit_days');

        if ($days <= 0 || !$owner->isInDB() || Permission::checkMember($owner, 'ADMIN')) {
            return null;
        }

        if ($owner->ModeratedForums()->exists()) {
            return null;
        }

        $created = strtotime((string) $owner->Created);
        $ageInDays = (int) floor((DBDatetime::now()->getTimestamp() - $created) / 86400);

        if ($ageInDays >= $days) {
            return null;
        }

        return max(0, $ageInDays) + 1;
    }

    /**
     * Whether this member has hit their hourly limit for starting new topics.
     */
    public function hasReachedNewTopicLimit(): bool
    {
        $limit = $this->getNewTopicLimitPerHour();

        if ($limit === null) {
            return false;
        }

        $since = date('Y-m-d H:i:s', DBDatetime::now()->getTimestamp() - 3600);

        $recent = ForumThread::get()->filter([
            'AuthorID' => $this->getOwner()->ID,
            'Created:GreaterThan' => $since,
        ])->count();

        return $recent >= $limit;
    }

    /**
     * Whether this member may delete their own account from the forum
     * profile. Disabled with ForumMemberProfile.allow_account_deletion, and
     * never allowed for admins (so a site can't lose its last admin this way).
     */
    public function canDeleteForumAccount(): bool
    {
        $owner = $this->getOwner();

        if (!$owner->isInDB() || !ForumMemberProfile::config()->get('allow_account_deletion')) {
            return false;
        }

        if (Permission::checkMember($owner, 'ADMIN')) {
            return false;
        }

        $result = true;
        $owner->extend('updateCanDeleteForumAccount', $result);

        return (bool) $result;
    }

    /**
     * Delete this member's account. Their posts and threads are kept and shown
     * as from an anonymous user; their subscriptions and avatar are removed.
     */
    public function deleteForumAccount(): void
    {
        $owner = $this->getOwner();

        $owner->extend('onBeforeDeleteForumAccount');

        foreach (ForumThreadSubscription::get()->filter('MemberID', $owner->ID) as $subscription) {
            $subscription->delete();
        }

        foreach (ForumThreadReadState::get()->filter('MemberID', $owner->ID) as $state) {
            $state->delete();
        }

        $avatar = $owner->Avatar();

        if ($avatar && $avatar->exists()) {
            $avatar->deleteFile();
            $avatar->delete();
        }

        $owner->delete();
    }

    /**
     * Posts older than this are treated as read: the later of when the member
     * joined and when they last used "mark all as read".
     */
    public function getForumReadBaseline(): string
    {
        $owner = $this->getOwner();
        $dates = array_filter([(string) $owner->Created, (string) $owner->ForumReadAllBefore]);

        return $dates ? max($dates) : DBDatetime::now()->Rfc2822();
    }

    /**
     * Mark every thread in every forum as read.
     */
    public function markAllForumsRead(): void
    {
        $owner = $this->getOwner();
        $owner->ForumReadAllBefore = DBDatetime::now()->Rfc2822();
        $owner->write();

        // Individual read states are now superseded
        foreach (ForumThreadReadState::get()->filter('MemberID', $owner->ID) as $state) {
            $state->delete();
        }
    }

    public function isModeratingForum(Forum $forum): bool
    {
        $moderatorIds = $forum->Moderators() ? $forum->Moderators()->getIdList() : [];
        return in_array($this->owner->ID, $moderatorIds);
    }


    /**
     * Get the fields needed by the forum module.
     */
    public function getForumFields(): FieldList
    {

        $gravatarText = ForumHolder::get()->filter([
            "AllowGravatars" => 1
        ])->exists() ? '<small>' . _t('ForumMemberExtension.CANGRAVATAR', 'If you use Gravatars then leave this blank') . '</small>' : "";

        $avatarField = FileField::create('Avatar', _t('ForumMemberExtension.AVATAR', 'Avatar Image') . ' ' . $gravatarText);
        $avatarField->setFolderName(ForumHolder::config()->get('avatars_folder'));
        $avatarField->getValidator()->setAllowedExtensions(['jpg', 'jpeg', 'gif', 'png']);

        $personalDetailsFields = CompositeField::create([
            LiteralField::create("PersonalDetails", "<h2>" . _t('ForumMemberExtension.PERSONAL', 'Personal Details') . "</h2>"),
            TextField::create("Nickname", _t('ForumMemberExtension.NICKNAME', 'Nickname')),
            FieldGroup::create([
                TextField::create("FirstName", _t('ForumMemberExtension.FIRSTNAME', 'First name')),
                CheckboxField::create("FirstNamePublic", _t('ForumMemberExtension.FIRSTNAMEPUBLIC', 'Public?'), 1),
            ]),
            FieldGroup::create([
                TextField::create("Surname", _t('ForumMemberExtension.SURNAME', 'Surname')),
                CheckboxField::create("SurnamePublic", _t('ForumMemberExtension.SURNAMEPUBLIC', 'Public?'), 1),
            ]),
            FieldGroup::create([
                EmailField::create("Email", _t('ForumMemberExtension.EMAIL', 'Email')),
                CheckboxField::create("EmailPublic", _t('ForumMemberExtension.EMAILPUBLIC', 'Public?'), 1),
            ]),
            PasswordField::create("Password", _t('ForumMemberExtension.PASSWORD', 'Password')),
            $avatarField,
            TextareaField::create("Signature", _t('ForumMemberExtension.SIGNATURE', 'Signature')),
        ]);

        $fieldset = FieldList::create(
            $personalDetailsFields
        );

        $isSuspended = $this->owner->IsSuspended();

        if ($isSuspended) {
            $fieldset->insertAfter(
                'Blurb',
                LiteralField::create(
                    'SuspensionNote',
                    '<p class="message warning suspensionWarning">' . $this->ForumSuspensionMessage() . '</p>'
                ),
            );
        }

        $this->owner->extend('updateForumFields', $fieldset);

        return $fieldset;
    }

    /**
     * Get the fields needed by the forum module
     *
     * @param bool $needPassword Should a password be required?
     * @return Validator Returns a Validator for the fields required for the
     *                              registration of new users
     */
    public function getForumValidator($needPassword = true)
    {
        if ($needPassword) {
            $validator = RequiredFieldsValidator::create(["Nickname", "Email", "Password"]);
        } else {
            $validator = RequiredFieldsValidator::create(["Nickname", "Email"]);
        }

        $this->getOwner()->extend('updateForumValidator', $validator);

        return $validator;
    }


    public function updateCMSFields(FieldList $fields)
    {
        $allForums = Forum::get();
        $fields->removeByName([
            'UUID',
            'FirstNamePublic',
            'SurnamePublic',
            'EmailPublic',
            'CountryPublic',
            'ForumRank',
            'ForumStatus',
            'LastViewed',
            'SuspendedUntil',
            'Avatar',
            'Nickname',
            'ModeratedForums',
            'Signature',
            'ForumPosts'
        ]);


        $avatarField = FileField::create('Avatar', _t('ForumMemberExtension.UPLOADAVATAR', 'Upload avatar'));
        $avatarField->getValidator()->setAllowedExtensions(['jpg', 'jpeg', 'gif', 'png']);

        $fields->addFieldsToTab('Root.Forum', [
            TextField::create('Nickname', _t('ForumMemberExtension.NICKNAME', 'Nickname')),
            DropdownField::create("ForumRank", _t('ForumMemberExtension.FORUMRANK', "User rating"), [
                "Community Member" => _t('ForumMemberExtension.COMMEMBER', 'Community Member'),
                "Administrator" => _t('ForumMemberExtension.ADMIN', 'Administrator'),
                "Moderator" => _t('ForumMemberExtension.MOD', 'Moderator')
            ]),
            $avatarField,
            DropdownField::create("ForumStatus", _t('ForumMemberExtension.FORUMSTATUS', "Forum status"), [
                "Normal" => _t('ForumMemberExtension.NORMAL', 'Normal'),
                "Banned" => _t('ForumMemberExtension.BANNED', 'Banned'),
                "Ghost" => _t('ForumMemberExtension.GHOST', 'Ghost')
            ]),
            TextareaField::create("Signature", _t('ForumMemberExtension.SIGNATURE', 'Signature')),
        ]);

        $forums = $allForums->map('ID', 'Title');

        $fields->addFieldsToTab('Root.Forum', [
            CheckboxSetField::create('ModeratedForums', _t('ForumMemberExtension.MODERATEDFORUMS', 'Moderated forums'), $forums)
        ]);

        $fields->addFieldsToTab('Root.Forum', [
            GridField::create(
                "ForumPosts",
                _t('ForumMemberExtension.FORUMPOSTS', 'Forum posts'),
                $this->owner->ForumPosts(),
                GridFieldConfig_RecordViewer::create()
            )
        ]);
    }

    public function IsSuspended(): bool
    {
        $suspendedUntil = $this->owner->dbObject('SuspendedUntil');
        if ($suspendedUntil && $suspendedUntil->exists()) {
            return !$suspendedUntil->InPast();
        }

        return false;
    }


    public function IsBanned(): bool
    {
        return $this->owner->ForumStatus == 'Banned';
    }


    public function IsGhost(): bool
    {
        return $this->owner->ForumStatus == 'Ghost' && $this->owner->ID !== Security::getCurrentUser()->ID;
    }


    /**
     * Can the current user edit the given member?
     *
     * @return true if this member can be edited, false otherwise
     */
    public function canEdit($member = null)
    {
        if (!$member) {
            $member = Security::getCurrentUser();
        }

        if ($this->owner->ID == Security::getCurrentUser()->ID) {
            return true;
        }

        if ($member) {
            return $member->can('AdminCMS');
        }

        return false;
    }


    /**
     * Used in preference to the Nickname field on templates
     *
     * Provides a default for the nickname field (first name, or "Anonymous
     * User" if that's not set)
     */
    public function Nickname()
    {
        if ($this->owner->Nickname) {
            return $this->owner->Nickname;
        } elseif ($this->owner->FirstName) {
            return $this->owner->FirstName;
        } elseif ($this->owner->Surname) {
            return $this->owner->Surname;
        } else {
            return _t('ForumMemberExtension.ANONYMOUS', 'Anonymous user');
        }
    }

    /**
     * Return the url of the avatar or gravatar of the selected user.
     * Checks to see if the current user has an avatar, if they do use it
     * otherwise query gravatar.com
     */
    public function getFormattedAvatar(): string
    {
        $default = Forum::config()->get('default_avatar_url');
        $size = (int) Forum::config()->get('avatar_size') ?: 240;

        // if they have uploaded an image
        if ($this->owner->AvatarID) {
            $avatar = Image::get()->byID($this->owner->AvatarID);

            if ($avatar && $avatar->exists()) {
                return $avatar->ScaleMaxWidth($size)->URL;
            }
        }

        // If Gravatar is enabled, allow the selection of the type of default Gravatar.
        if ($holder = ForumHolder::get()->filter('AllowGravatars', 1)->first()) {
            // If the GravatarType is one of the special types (mp, identicon,
            // etc) use it, otherwise fall back to the configured default image.
            if ($holder->GravatarType) {
                $default = $holder->GravatarType;
            }

            $hash = md5(strtolower(trim((string) $this->owner->Email)));
            $params = ['s' => $size];

            if ($default) {
                $params['d'] = $default;
            }

            return 'https://www.gravatar.com/avatar/' . $hash . '?' . http_build_query($params);
        }

        return $default ?? "";
    }

    /**
     * Conditionally includes admin email address (hence we can't simply generate this
     * message in templates). We don't need to spam protect the email address as
     * the note only shows to logged-in users.
     */
    public function ForumSuspensionMessage(): string
    {
        $msg = _t('ForumMemberExtension.SUSPENSIONNOTE', 'This forum account has been suspended.');
        $adminEmail = Email::config()->get('admin_email');

        if ($adminEmail) {
            $msg .= ' ' . sprintf(
                _t('ForumMemberExtension.SUSPENSIONEMAILNOTE', 'Please contact %s to resolve this issue.'),
                $adminEmail
            );
        }
        return $msg;
    }
}
