<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Family screen - general texts
    |--------------------------------------------------------------------------
    */

    'title' => 'Family members',
    'manage' => 'Manage adult and child members in your family: invite, edit and remove.',

    'adults' => 'Adults',
    'kids' => 'Kids',

    'role' => 'Family role',
    'roleInFamily' => 'Role in family',

    /*
    |--------------------------------------------------------------------------
    | Buttons / actions
    |--------------------------------------------------------------------------
    */

    'invite' => [
        'send' => 'Send invite',
    ],

    'btn' => [
        'createChild' => 'Add child',
    ],

    /*
    |--------------------------------------------------------------------------
    | Empty states
    |--------------------------------------------------------------------------
    */

    'empty' => [
        'adults' => 'There are no adult family members yet.',
        'kids' => 'There are no children added yet.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Confirmation dialogs
    |--------------------------------------------------------------------------
    */

    'confirm' => [
        'removeAdult' => 'Are you sure you want to remove this adult family member?',
        'removeKid' => 'Are you sure you want to remove this child?',
    ],

    /*
    |--------------------------------------------------------------------------
    | Form hints
    |--------------------------------------------------------------------------
    */

    'newPasswordOptional' => 'New password (optional)',

    /*
    |--------------------------------------------------------------------------
    | Toast messages (used in frontend)
    |--------------------------------------------------------------------------
    */

    'toast' => [
        'inviteSent' => 'Invite sent.',
        'inviteFailed' => 'Failed to send invite.',
        'saved' => 'Changes saved.',
        'saveFailed' => 'Failed to save changes.',
        'removed' => 'Member removed.',
        'removeFailed' => 'Failed to remove member.',
        'childCreated' => 'Child has been added.',
        'childCreateFailed' => 'Failed to add child.',
        'childRemoved' => 'Child has been removed.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Backend messages (adults + children)
    |--------------------------------------------------------------------------
    */

    'backend' => [
        // adults
        'invited' => 'An adult family member has been invited.',
        'updated' => 'Adult family member details have been updated.',
        'deleted' => 'Adult family member has been removed.',
        'must_have_admin' => 'At least one family administrator must remain.',
        'cannot_delete_self' => 'You cannot remove yourself.',
        'cannot_delete_last_admin' => 'You cannot remove the last family administrator.',

        // children
        'child_created' => 'Child has been added. If an email was provided, an invite has been sent.',
        'child_updated' => 'Child details have been updated.',
        'child_deleted' => 'Child has been removed.',
        'cannot_edit_child' => 'You cannot edit this child.',
        'cannot_delete_child' => 'You cannot delete this child.',
    ],
    'validation' => [
        'email_or_username_required' => 'Either email or username must be provided.',
    ],
];
