<?php

namespace App\Policies;

use App\Models\Requirement;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class RequirementPolicy
{
    /**
     * Determine whether the user can update the requirement.
     */
    public function update(User $user, Requirement $requirement): Response
    {
        return $user->id === $requirement->project->user_id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
