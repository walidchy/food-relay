<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use Illuminate\Http\Request;

abstract class Controller
{
    protected function organization(Request $request, array $roles = []): Organization
    {
        $organization = $request->user()->organization;
        abort_unless($organization && ($roles === [] || in_array($organization->kind, $roles, true)), 403);

        return $organization;
    }
}
