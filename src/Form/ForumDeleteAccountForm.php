<?php

namespace FullscreenInteractive\SilverStripe\Forum\Form;

use SilverStripe\Core\Injector\Injector;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\FormAction;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\PasswordField;
use SilverStripe\Forms\Validation\RequiredFieldsValidator;
use SilverStripe\Security\IdentityStore;
use SilverStripe\Security\MemberAuthenticator\MemberAuthenticator;
use SilverStripe\Security\Security;

/**
 * Lets a member permanently delete their own forum account.
 */
class ForumDeleteAccountForm extends Form
{
    public function __construct($controller, $name)
    {
        $fields = FieldList::create([
            LiteralField::create(
                'DeleteAccountHelp',
                '<p class="message warning">' . _t(
                    'ForumMemberProfile.DELETEACCOUNTHELP',
                    'Deleting your account removes your profile and logs you out. This can\'t be undone. '
                    . 'Your posts stay in the forum so conversations still make sense, '
                    . 'but they will no longer show your name.'
                ) . '</p>'
            ),
            PasswordField::create('Password', _t('ForumMemberProfile.CONFIRMPASSWORD', 'Your password')),
            CheckboxField::create(
                'ConfirmDelete',
                _t('ForumMemberProfile.CONFIRMDELETE', 'I understand my account will be permanently deleted')
            ),
        ]);

        $actions = FieldList::create([
            FormAction::create('doDeleteAccount', _t('ForumMemberProfile.DELETEACCOUNT', 'Delete my account'))
                ->addExtraClass('forum__delete-account-action'),
        ]);

        parent::__construct(
            $controller,
            $name,
            $fields,
            $actions,
            RequiredFieldsValidator::create(['Password', 'ConfirmDelete'])
        );
    }

    public function doDeleteAccount($data, $form)
    {
        $controller = $this->getController();
        $member = Security::getCurrentUser();

        if (!$member) {
            return Security::permissionFailure($controller);
        }

        if (!$member->canDeleteForumAccount()) {
            $this->sessionError(_t(
                'ForumMemberProfile.CANTDELETEACCOUNT',
                'Your account can\'t be deleted here. Please contact an administrator.'
            ));

            return $controller->redirectBack();
        }

        $authenticator = Injector::inst()->get(MemberAuthenticator::class);
        $result = $authenticator->checkPassword($member, (string) ($data['Password'] ?? ''));

        if (!$result->isValid()) {
            $this->sessionError(_t('ForumMemberProfile.WRONGPASSWORD', 'That password is incorrect.'));

            return $controller->redirectBack();
        }

        Injector::inst()->get(IdentityStore::class)->logOut($controller->getRequest());

        $member->deleteForumAccount();

        return $controller->redirect($controller->Link('deleted'));
    }
}
