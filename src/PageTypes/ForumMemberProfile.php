<?php

namespace FullscreenInteractive\SilverStripe\Forum\PageTypes;

use Page;
use SilverStripe\Forms\HTMLEditor\HTMLEditorField;
use SilverStripe\Forms\TextField;

class ForumMemberProfile extends Page
{
    private static string $table_name = 'ForumMemberProfile';

    private static ?string $cms_icon_class = 'font-icon-p-profile';

    /**
     * Let members delete their own account from their profile.
     */
    private static bool $allow_account_deletion = true;

    /**
     * Use members' nicknames in profile URLs (e.g. profile/show/jane) rather
     * than their UUID. Links by UUID keep working either way.
     */
    private static bool $friendly_urls = true;

    private static array $db = [
        "ProfileSubtitle" => "Varchar(200)",
        "ProfileAbstract" => "HTMLText",
        "ProfileModify" => "HTMLText",
        "ProfileAdd" => "HTMLText",
    ];

    private static array $defaults = [
        "ProfileSubtitle" => "Edit Your Profile",
        "ProfileAbstract" => "<p>Please fill out the fields below. You can choose whether some are publically visible by using the checkbox for each one.</p>",
        "ProfileModify" => "<p>Thanks, your member profile has been modified.</p>",
        "ProfileAdd" => "<p>Thanks, you are now signed up to the forum.</p>",
    ];

    /**
     * The forum holder this profile page belongs to: its parent, or the first
     * forum holder on the site.
     */
    public function getForumHolder(): ?ForumHolder
    {
        $parent = $this->Parent();

        if ($parent instanceof ForumHolder) {
            return $parent;
        }

        return ForumHolder::get()->first();
    }

    public function getCMSFields()
    {
        $fields = parent::getCMSFields();

        $fields->addFieldsToTab('Root.Main', [
            TextField::create('ProfileSubtitle', 'Profile Subtitle'),
            HTMLEditorField::create('ProfileAbstract', 'Profile Abstract'),
            HTMLEditorField::create('ProfileModify', 'Profile Modify'),
            HTMLEditorField::create('ProfileAdd', 'Profile Add'),
        ]);

        return $fields;
    }
}
