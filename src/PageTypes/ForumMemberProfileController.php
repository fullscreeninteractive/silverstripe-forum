<?php

namespace FullscreenInteractive\SilverStripe\Forum\PageTypes;

use SilverStripe\ORM\FieldType\DBField;
use FullscreenInteractive\SilverStripe\Forum\Form\ForumDeleteAccountForm;
use FullscreenInteractive\SilverStripe\Forum\Form\ForumProfileForm;
use FullscreenInteractive\SilverStripe\Forum\Form\ForumRegistrationForm;
use PageController;
use FullscreenInteractive\SilverStripe\Forum\Model\Post;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

/**
 * ForumMemberProfile is the profile pages for a given ForumMember
 *
 * @package forum
 */
class ForumMemberProfileController extends PageController
{

    private static $allowed_actions = [
        'show',
        'register',
        'RegistrationForm',
        'edit',
        'EditProfileForm',
        'thanks',
        'delete',
        'DeleteAccountForm',
        'deleted',
    ];

    /**
     * Return a set of {@link Forum} objects that this member is a moderator of.
     */
    public function ModeratedForums()
    {
        $member = $this->Member();
        return $member ? $member->ModeratedForums() : null;
    }


    public function show()
    {
        $member = $this->Member();

        if (!$member) {
            return $this->httpError(404);
        }

        return [
            "Title" => _t('ForumMemberProfile.FORUMTITLE', 'Forum'),
            "Subtitle" => $this->data()->dbObject('ProfileSubtitle'),
            "Abstract" => $this->data()->dbObject('ProfileAbstract'),
            "Form" => $this->EditProfileForm()
        ];
    }

    /**
     * Get the latest 10 posts by this member
     */
    public function LatestPosts()
    {
        return Post::get()
            ->filter('AuthorID', (int)$this->urlParams['ID'])
            ->limit(10, 0)
            ->sort('Created', 'DESC')
            ->filterByCallback(function ($post) {
                return $post->canView();
            });
    }


    /**
     * Show the registration form
     */
    public function register()
    {
        return [
            "Title" => _t('ForumMemberProfile.FORUMREGTITLE', 'Forum Registration'),
            "Subtitle" => _t('ForumMemberProfile.REGISTER', 'Register'),
            "Abstract" => $this->data()->dbObject('ProfileAbstract'),
        ];
    }


    /**
     * Factory method for the registration form
     */
    public function RegistrationForm(): ForumRegistrationForm
    {
        return ForumRegistrationForm::create($this, 'RegistrationForm');
    }


    /**
     * Edit profile
     *
     * @return array Returns an array to render the edit profile page.
     */
    public function edit()
    {
        $holder = ForumHolder::get()->first();
        $form = $this->EditProfileForm();

        if (!$form && Security::getCurrentUser()) {
            $form = "<p class=\"error message\">" . _t('ForumMemberProfile.WRONGPERMISSION', 'You don\'t have the permission to edit that member.') . "</p>";
        } elseif (!$form) {
            return $this->redirect($this->Member()->getMemberProfileLink());
        }

        return [
            "Title" => _t('ForumMemberProfile.FORUMTITLE', 'Edit Profile'),
            "Subtitle" => $holder->ProfileSubtitle,
            "Abstract" => $holder->ProfileAbstract,
            "Form" => $form
        ];
    }


    /**
     * Factory method for the edit profile form
     */
    /**
     * Confirm deleting the current member's account.
     */
    public function delete()
    {
        $member = Security::getCurrentUser();

        if (!$member) {
            return Security::permissionFailure($this);
        }

        if (!$member->canDeleteForumAccount()) {
            return $this->httpError(403);
        }

        return [
            'Title' => _t('ForumMemberProfile.DELETEACCOUNTTITLE', 'Delete account'),
            'Subtitle' => _t('ForumMemberProfile.DELETEACCOUNTTITLE', 'Delete account'),
            'Form' => $this->DeleteAccountForm(),
        ];
    }

    public function DeleteAccountForm(): ForumDeleteAccountForm
    {
        return ForumDeleteAccountForm::create($this, __FUNCTION__);
    }

    /**
     * Shown after a member deletes their account.
     */
    public function deleted()
    {
        return [
            'Title' => _t('ForumMemberProfile.DELETEACCOUNTTITLE', 'Delete account'),
            'Form' => DBField::create_field('HTMLFragment', '<p>' . _t(
                'ForumMemberProfile.ACCOUNTDELETED',
                'Your account has been deleted.'
            ) . '</p>'),
        ];
    }

    public function EditProfileForm(): ForumProfileForm
    {
        return ForumProfileForm::create($this, __FUNCTION__);
    }


    /**
     * Print the "thank you" page
     *
     * Used after saving changes to a member profile.
     *
     * @return array Returns the needed data to render the page.
     */
    public function thanks()
    {
        $holder = ForumHolder::get()->first();

        return [
            "Form" => $holder?->ProfileModify
        ];
    }


    /**
     * Return the with the passed ID (via URL parameters) or the current user
     */
    public function Member(): ?Member
    {
        $id = $this->getRequest()->param('ID');

        if ($id === null || $id === '') {
            return Security::getCurrentUser();
        }

        $id = rawurldecode((string) $id);

        // Friendly URLs use the nickname; older links use the UUID
        return Member::get()->filter('Nickname', $id)->first()
            ?? Member::get()->filter('UUID', $id)->first();
    }
}
