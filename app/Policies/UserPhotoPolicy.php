<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserPhoto;

class UserPhotoPolicy
{
    public function manage(User $user, UserPhoto $photo): bool
    {
        return $photo->user_id === $user->id;
    }
}
