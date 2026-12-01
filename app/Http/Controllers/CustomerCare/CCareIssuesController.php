<?php

namespace App\Http\Controllers\CustomerCare;

use App\Http\Controllers\CustomerCare\Concerns\AttachesAllIssuesLinkFields;
use App\Http\Controllers\CustomerCare\Concerns\HasOptionalOrderNumberField;
use App\Models\User;
use App\Support\SuperAdminAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CCareIssuesController extends IssueBoardControllerBase
{
    use AttachesAllIssuesLinkFields;
    use HasOptionalOrderNumberField;

    /** Besides managers (and admins), only this account may edit the Root Cause Found / Root Cause Fixed columns. */
    public const EDITOR_EMAILS = ['customercare1@5core.com'];

    /** Managers (manager / admin / super admin) and the named customer-care account may edit existing rows. */
    public static function userCanEdit(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if (SuperAdminAccess::isRoleAdmin($user)) {
            return true;
        }

        return in_array(strtolower(trim((string) $user->email)), self::EDITOR_EMAILS, true);
    }

    private function denyEdit(): JsonResponse
    {
        return response()->json(['message' => 'Only managers and customercare1@5core.com can edit the Root Cause columns.'], 403);
    }

    protected function viewName(): string
    {
        return 'customer-care.c_care_issues';
    }

    protected function issuesTable(): string
    {
        return 'c_care_issue_issues';
    }

    protected function historyTable(): string
    {
        return 'c_care_issue_issue_histories';
    }

    protected function moduleKey(): string
    {
        return 'c_care_issues';
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (! self::userCanEdit(auth()->user())) {
            return $this->denyEdit();
        }

        return parent::update($request, $id);
    }

    public function updateTotalLoss(Request $request, int $id): JsonResponse
    {
        if (! self::userCanEdit(auth()->user())) {
            return $this->denyEdit();
        }

        return parent::updateTotalLoss($request, $id);
    }

    /** Tracking ID and Link are read-only here; they come from All Issues by order number. */
    public function issuesIndex(): JsonResponse
    {
        $body = parent::issuesIndex()->getData(true);
        $body['data'] = $this->attachAllIssuesLinkFields($body['data'] ?? []);

        return response()->json($body);
    }
}
