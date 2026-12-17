<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Shared by DepartmentController and DivisionController, which both save
 * from the unified "Departments & Divisions" page (organization.index) and,
 * for backwards compatibility, from wherever they were posted before (the
 * default is still the Members page).
 *
 * 'departments.index' / 'divisions.index' are accepted as return_to values
 * because those were the values the two old pages sent; both now resolve to
 * the unified page.
 */
trait RedirectsToOrganization
{
    protected function organizationRedirect(Request $request): RedirectResponse
    {
        $returnToOrganization = in_array(
            $request->input('return_to'),
            ['organization.index', 'departments.index', 'divisions.index'],
            true,
        );

        return redirect()->route($returnToOrganization ? 'organization.index' : 'members.index');
    }
}
