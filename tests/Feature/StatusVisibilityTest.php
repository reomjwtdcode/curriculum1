<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Approval\ApprovalStatus;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\PublishesApprovedCurricula;
use Tests\TestCase;

/**
 * Which statuses each office role sees (Dec 10, 2026): the OAD Admin only curricula OLOI has approved (Waiting for
 * CHED and Approved), the OLOI Approver and Viewer everything but Draft. Super Admin and Chairs are unchanged.
 */
class StatusVisibilityTest extends TestCase
{
    use PublishesApprovedCurricula;

    private const OLOI_STATUSES = [
        ApprovalStatus::APPROVED, ApprovalStatus::AWAITING_CHED, ApprovalStatus::SUBMITTED, ApprovalStatus::RETURNED,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_each_office_role_opens_only_its_statuses(): void
    {
        $ids = $this->oneRecordPerStatus();
        $scope = app(AccessScope::class);
        $everyStatus = array_keys(ApprovalStatus::LABELS);
        $expected = [
            Roles::SUPER_ADMIN => $everyStatus,
            Roles::OAD_ADMIN => [ApprovalStatus::APPROVED, ApprovalStatus::AWAITING_CHED],
            Roles::OLOI_APPROVER => self::OLOI_STATUSES,
            Roles::OLOI_VIEWER => self::OLOI_STATUSES,
        ];
        foreach ($expected as $role => $statuses) {
            $user = $this->userWithRole($role);
            $seen = array_keys(array_filter($ids, fn (string $id) => $scope->canView($user, $this->savedRecord($id))));
            $this->assertSame($statuses, $seen, $role);
            $this->assertSame($statuses, $scope->visibleStatuses($user), $role);
        }

        // The Department Chair still sees every status of its programs.
        $chair = auth()->user();
        $seen = array_keys(array_filter($ids, fn (string $id) => $scope->canView($chair, $this->savedRecord($id))));
        $this->assertSame($everyStatus, $seen);
        $this->assertSame($everyStatus, $scope->visibleStatuses($chair));
    }

    public function test_hidden_curricula_stay_hidden_behind_direct_links(): void
    {
        $ids = $this->oneRecordPerStatus();
        $draft = $ids[ApprovalStatus::DRAFT];
        $waiting = $ids[ApprovalStatus::AWAITING_CHED];
        $reset = $this->publishApproved([$this->bsitRow()]);
        $this->changeSavedRecord($reset, [
            'approval_status' => ApprovalStatus::DRAFT, 'approval_reset_at' => now()->toIso8601String(),
        ]);

        $this->actingAs($this->userWithRole(Roles::OAD_ADMIN));
        $this->get('/?curriculum='.$draft.'&scope=all')->assertOk()
            ->assertDontSee(route('curricula.change-log', $draft), false);
        $this->get(route('curricula.change-log', $draft))->assertForbidden();
        // The BOR number is still entered while the curriculum is Waiting for CHED.
        $this->get('/?curriculum='.$waiting.'&scope=all')->assertOk()
            ->assertSee('/curricula/'.$waiting.'/oad-details');

        // An approved curriculum the Admin reset to Draft disappears for OLOI; For Revision stays.
        $this->actingAs($this->userWithRole(Roles::OLOI_VIEWER));
        $this->get(route('curricula.change-log', $reset))->assertForbidden();
        $this->get(route('curricula.change-log', $ids[ApprovalStatus::RETURNED]))->assertOk();
    }

    public function test_catalog_lists_and_filters_only_visible_statuses(): void
    {
        $this->oneRecordPerStatus();
        $titles = [
            ApprovalStatus::APPROVED => 'OAD checklist test', ApprovalStatus::AWAITING_CHED => 'Waiting for CHED curriculum',
            ApprovalStatus::SUBMITTED => 'For Approval curriculum', ApprovalStatus::DRAFT => 'Draft curriculum',
            ApprovalStatus::RETURNED => 'For Revision curriculum',
        ];
        $cards = ['', ApprovalStatus::APPROVED, ApprovalStatus::AWAITING_CHED, ApprovalStatus::SUBMITTED];
        $expected = [
            Roles::OAD_ADMIN => [[ApprovalStatus::APPROVED, ApprovalStatus::AWAITING_CHED], ['', ApprovalStatus::APPROVED, ApprovalStatus::AWAITING_CHED]],
            Roles::OLOI_VIEWER => [self::OLOI_STATUSES, $cards],
        ];
        foreach ($expected as $role => [$statuses, $statusCards]) {
            $this->actingAs($this->userWithRole($role));
            $html = $this->get('/?scope=all')->assertOk()->getContent();
            foreach ($titles as $status => $title) {
                $this->assertSame(in_array($status, $statuses, true), str_contains($html, $title), $role.': '.$title);
            }
            $this->assertSame(['', ...$statuses], $this->selectOptions($html, 'curriculum-status'), $role);
            $this->assertSame($statusCards, $this->statusCards($html), $role);
        }

        // The Department Chair keeps every status in the filter.
        $this->actingAs($this->chair());
        $this->assertSame(['', ...array_keys(ApprovalStatus::LABELS)], $this->selectOptions($this->get('/?scope=all')->getContent(), 'curriculum-status'));
    }

    public function test_oloi_queue_never_lists_drafts(): void
    {
        $this->oneRecordPerStatus();
        $this->actingAs($this->userWithRole(Roles::OLOI_APPROVER));

        $this->get('/curricula/approvals?status='.ApprovalStatus::DRAFT)->assertSessionHasErrors('status');
        $html = $this->get('/curricula/approvals?status=')->assertOk()
            ->assertSee('For Approval curriculum')->assertSee('For Revision curriculum')
            ->assertDontSee('Draft curriculum')->getContent();
        $this->assertSame(['', ...self::OLOI_STATUSES], $this->selectOptions($html, 'approval-status-filter'));
    }

    public function test_a_hidden_newer_draft_is_neither_announced_nor_logged(): void
    {
        $approved = $this->publishApproved([$this->bsitRow()]);
        $this->withCredentials();
        auth()->user()->givePermissionTo('curricula.revise-approved');
        $revision = $this->saveCorrection($approved, 'Hidden revision title');
        $this->assertSame(ApprovalStatus::DRAFT, $this->savedRecord($revision)['approval_status']);
        $log = route('curricula.change-log', $approved);
        $page = '/?curriculum='.$approved.'&scope=all';

        // The Chair sees the whole series, the newer draft's edits included, and is told about the proposal.
        $this->get($log)->assertOk()->assertSee('Curriculum created')->assertSee('Hidden revision title');
        $this->get($page)->assertOk()->assertSee('A proposal is in progress');
        // OLOI sees the approved version and its own history, not the draft revision it cannot open.
        $this->actingAs($this->userWithRole(Roles::OLOI_VIEWER));
        $this->get($log)->assertOk()->assertSee('Curriculum created')->assertDontSee('Hidden revision title');
        $this->get($page)->assertOk()->assertDontSee('A proposal is in progress')
            ->assertDontSee(route('curricula.index', ['curriculum' => $revision, 'scope' => 'all']), false);
    }

    public function test_oad_admin_cannot_manage_review(): void
    {
        $approved = $this->publishApproved([$this->bsitRow()]);
        $manage = route('curricula.review.manage', $approved);

        $this->actingAs($this->userWithRole(Roles::OAD_ADMIN));
        $this->get('/?curriculum='.$approved.'&scope=all')->assertOk()
            ->assertSee('/curricula/'.$approved.'/oad-details')->assertDontSee($manage, false);
        $this->post($manage, ['action' => 'reset-status', 'review_token' => 'any'])->assertForbidden();
        $this->assertSame(ApprovalStatus::APPROVED, $this->savedRecord($approved)['approval_status']);

        // The Super Admin keeps it.
        $this->actingAs($this->userWithRole(Roles::SUPER_ADMIN));
        $this->get('/?curriculum='.$approved.'&scope=all')->assertOk()->assertSee($manage, false);
    }

    /** The option values of one <select>, in page order. */
    private function selectOptions(string $html, string $selectId): array
    {
        $this->assertSame(1, preg_match('/<select[^>]*id="'.$selectId.'".*?<\/select>/s', $html, $select), $selectId);
        preg_match_all('/<option\s+value="([^"]*)"/', $select[0], $values);

        return $values[1];
    }

    /** The statuses of the catalog's status cards ('' is "Curriculum records"), in page order. */
    private function statusCards(string $html): array
    {
        preg_match_all('/data-action="filterStatus"\s+data-value="([^"]*)"/', $html, $values);

        return $values[1];
    }

    private function chair(): User
    {
        return User::where('email', 'chair@example.test')->firstOrFail();
    }

    /** One saved curriculum per status, in ApprovalStatus::LABELS order. @return array<string, string> status => ID */
    private function oneRecordPerStatus(): array
    {
        $ids = [];
        foreach (array_keys(ApprovalStatus::LABELS) as $status) {
            if ($status === ApprovalStatus::APPROVED) {
                $ids[$status] = $this->publishApproved([$this->bsitRow()]);

                continue;
            }
            $ids[$status] = $this->submittableDraft([$this->bsitRow()]);
            $this->changeSavedRecord($ids[$status], [
                'approval_status' => $status, 'label' => ApprovalStatus::LABELS[$status].' curriculum',
            ]);
        }

        return $ids;
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
