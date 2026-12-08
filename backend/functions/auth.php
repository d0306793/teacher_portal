<?php

/*
|--------------------------------------------------------------------------
| AUTHENTICATION FUNCTIONS
|--------------------------------------------------------------------------
| This file will eventually contain functions for:
|
| - Logging users in
| - Verifying passwords
| - Generating authentication tokens
| - Identifying the current user
| - Checking roles
| - Checking teacher permissions
|
| We are starting with reusable role/permission helpers.
|--------------------------------------------------------------------------
*/


// Check whether the current user has one of the specified roles.
 // @param array $user
 // @param array $allowedRoles
 // @return bool
 
function userHasRole($user, $allowedRoles)
{

  // Make sure a role exists before attempting to compare it.
    if (!isset($user['role'])) {
        return false;
    }

    return in_array(
        $user['role'],
        $allowedRoles,
        true
    );
}


// Check whether a user is active.
 //
 // @param array $user
 // @return bool

function userIsActive($user)
{
    return isset($user['is_active']) &&
           (int)$user['is_active'] === 1;
}
