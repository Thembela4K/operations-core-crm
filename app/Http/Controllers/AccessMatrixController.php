<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The access matrix, printable with the same letterhead as other documents.
 */
class AccessMatrixController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();

        // Management, the BDM and HR own this document; everyone else reads
        // their own capabilities in the portal.
        abort_unless(
            $user->isManagingDirector() || $user->hasRole(\App\Models\User::ROLE_DIRECTOR, \App\Models\User::ROLE_BUSINESS_ADMIN),
            403,
        );

        return view('documents.access-matrix');
    }
}
