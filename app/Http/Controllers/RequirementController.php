<?php

namespace App\Http\Controllers;

use App\Enums\RequirementStatus;
use App\Http\Requests\Requirements\UpdateRequirementRequest;
use App\Models\Project;
use App\Models\Requirement;
use Illuminate\Http\RedirectResponse;

class RequirementController extends Controller
{
    /**
     * Change the status of a requirement. Only the user can do this: the AI never marks anything as done.
     */
    public function update(UpdateRequirementRequest $request, Project $project, Requirement $requirement): RedirectResponse
    {
        $requirement->update(['status' => $request->enum('status', RequirementStatus::class)]);

        return to_route('projects.show', $project);
    }
}
