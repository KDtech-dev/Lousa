<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Ownership is enforced by querying through the teacher, so other teachers' records are never loaded. */
class AssessmentApplicationPolicy
{
    public function manage(User $user): Response
    {
        return $user->isTeacher()
            ? Response::allow()
            : Response::deny('Somente professores podem gerenciar aplicações.');
    }
}
