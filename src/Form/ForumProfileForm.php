<?php

namespace FullscreenInteractive\SilverStripe\Forum\Form;

use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\FormAction;
use SilverStripe\Forms\LiteralField;
use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumHolder;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

class ForumProfileForm extends Form
{
    public function __construct($controller, $name)
    {
        $fields = Member::singleton()->getForumFields();
        $validator = Member::singleton()->getForumValidator();

        $actions = FieldList::create([
            FormAction::create("doEditProfile", _t('ForumMemberProfile.SAVECHANGES', 'Save changes'))
        ]);

        $member = Security::getCurrentUser();

        if ($member && $member->canDeleteForumAccount()) {
            $fields->push(LiteralField::create(
                'DeleteAccountLink',
                sprintf(
                    '<p class="forum__delete-account"><a href="%s">%s</a></p>',
                    $controller->Link('delete'),
                    _t('ForumMemberProfile.DELETEACCOUNTLINK', 'Delete my account')
                )
            ));
        }

        parent::__construct($controller, $name, $fields, $actions, $validator);
    }


    /**
     * Save member profile action
     *
     * @param array $data
     * @param $form
     */
    public function doEditProfile($data, $form)
    {
        $controller = $this->getController();
        $member = Security::getCurrentUser();

        if (!$member) {
            return Security::permissionFailure($controller);
        }

        $existingMember = Member::get()->filter([
            'Email:nocase' => $data['Email'] ?? '',
            'ID:not' => $member->ID
        ])->first();

        if ($existingMember) {
            return $this->rejectProfile(
                $data,
                _t('ForumMemberProfile.EMAILEXISTS', 'Sorry, that email address already exists. Please choose another.')
            );
        }

        $nicknameCheck = Member::get()->filter([
            'Nickname:nocase' => $data['Nickname'] ?? '',
            'ID:not' => $member->ID
        ])->first();

        if ($nicknameCheck) {
            return $this->rejectProfile(
                $data,
                _t('ForumMemberProfile.NICKNAMEEXISTS', 'Sorry, that nickname already exists. Please choose another.')
            );
        }

        $form->saveInto($member);
        $member->write();

        $forumGroup = ForumHolder::getMemberGroup();

        if ($forumGroup && !$member->inGroup($forumGroup)) {
            $forumGroup->Members()->add($member);
        }

        $member->extend('onForumUpdateProfile', $controller->getRequest());

        return $controller->redirect($controller->Link('thanks'));
    }

    /**
     * Show an error on the form and send the member back to it.
     */
    protected function rejectProfile(array $data, string $message)
    {
        unset($data['Password']);

        $this->sessionMessage($message, 'bad');
        $this->setSessionData($data);

        return $this->getController()->redirectBack();
    }
}
