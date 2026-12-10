<?php

namespace FullscreenInteractive\SilverStripe\Forum\Form;

use FullscreenInteractive\SilverStripe\Forum\PageTypes\ForumHolder;
use SilverStripe\Control\Director;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\FormAction;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\HiddenField;
use SilverStripe\Security\IdentityStore;
use SilverStripe\Security\Member;

class ForumRegistrationForm extends Form
{
    public function __construct($controller, $name)
    {
        $request = $controller->getRequest();
        $fields = Member::singleton()->getForumFields();

        // If a BackURL is provided, make it hidden so the post-registration
        // can direct to it.
        if ($request && $request->getVar('BackURL')) {
            $fields->push(HiddenField::create('BackURL', 'BackURL', $request->getVar('BackURL')));
        }

        $validator = Member::singleton()->getForumValidator(true);

        $actions = FieldList::create([
            FormAction::create("doRegister", _t('ForumMemberProfile.REGISTER', 'Register'))
        ]);


        // Guard against automated spam registrations by optionally adding a field
        // that is supposed to stay blank (and is hidden from most humans).
        // The label and field name are intentionally common ("username"),
        // as most spam bots won't resist filling it out. The actual username field
        // on the forum is called "Nickname".
        if (ForumHolder::config()->get('use_honeypot_on_register')) {
            $fields->push(
                LiteralField::create(
                    'HoneyPot',
                    '<div style="position: absolute; left: -9999px;">' .
                    '<label for="RegistrationForm_username">' . _t('ForumMemberProfile.LeaveBlank', 'Don\'t enter anything here') . '</label>' .
                    '<input type="text" name="username" id="RegistrationForm_username" value="" />' .
                    '</div>'
                )
            );
        }

        parent::__construct($controller, $name, $fields, $actions, $validator);

        // Optional spam protection
        if (ForumHolder::config()->get('use_spamprotection_on_register')) {
            $this->enableSpamProtection();
        }
    }


    /**
     * Register a new member
     *
     * @param array $data User submitted data
     * @param Form $form The used form
     */
    public function doRegister($data, $form)
    {
        $controller = $this->getController();
        $request = $controller->getRequest();

        if (Member::get()->filter('Email:nocase', $data['Email'] ?? '')->exists()) {
            return $this->rejectRegistration(
                $data,
                _t('ForumMemberProfile.EMAILEXISTS', 'Sorry, that email address already exists. Please choose another.')
            );
        }

        if (Member::get()->filter('Nickname:nocase', $data['Nickname'] ?? '')->exists()) {
            return $this->rejectRegistration(
                $data,
                _t('ForumMemberProfile.NICKNAMEEXISTS', 'Sorry, that nickname already exists. Please choose another.')
            );
        }

        // create the new member
        $member = Member::create();
        $form->saveInto($member);
        $member->write();

        if ($forumGroup = ForumHolder::getMemberGroup()) {
            $member->Groups()->add($forumGroup);
        }

        Injector::inst()->get(IdentityStore::class)->logIn($member, false, $request);

        $member->extend('onForumRegister', $request);

        $backURL = $data['BackURL'] ?? null;

        if ($backURL && Director::is_site_url($backURL)) {
            return $controller->redirect($backURL);
        }

        $holder = $controller->hasMethod('getForumHolder') ? $controller->getForumHolder() : null;
        $holder = $holder ?: ForumHolder::get()->first();

        return $controller->redirect($holder ? $holder->Link() : Director::baseURL());
    }

    /**
     * Show an error on the form and send the member back to it, keeping what
     * they entered (except their password).
     */
    protected function rejectRegistration(array $data, string $message)
    {
        unset($data['Password']);

        $this->sessionMessage($message, 'bad');
        $this->setSessionData($data);

        return $this->getController()->redirectBack();
    }
}
