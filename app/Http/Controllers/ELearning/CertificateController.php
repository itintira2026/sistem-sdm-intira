<?php

namespace App\Http\Controllers\ELearning;

use App\Http\Controllers\Controller;
use App\Models\ELearning\ELearningAssignment;
use App\Services\ELearning\CertificateDataService;
use App\Services\ELearning\ELearningPermissionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class CertificateController extends Controller
{
    public function __construct(
        private readonly ELearningPermissionService $permissions,
        private readonly CertificateDataService $certificateData,
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $assignments = ELearningAssignment::query()
            ->where('user_id', $user->id)
            ->where(function ($query): void {
                $query->whereNotNull('completed_at')
                    ->orWhereIn('status', ['passed', 'failed', 'remedial', 'waiting_essay_review']);
            })
            ->with([
                'assignable',
                'parent.assignable',
                'assignedBy',
                'attempts' => fn ($q) => $q->whereNotNull('submitted_at')
                    ->with('assessment')
                    ->orderByDesc('attempt_number')
                    ->orderByDesc('id'),
            ])
            ->orderByDesc('completed_at')
            ->orderByDesc('assigned_at')
            ->paginate(15);

        $highlightId = (int) $request->query('highlight', 0);
        $highlightedAssignment = null;
        $nextEventModule = null;

        if ($highlightId > 0) {
            $highlightedAssignment = ELearningAssignment::query()
                ->where('user_id', $user->id)
                ->whereKey($highlightId)
                ->with(['assignable', 'parent.assignable', 'parent.children.assignable'])
                ->first();

            if ($highlightedAssignment && $highlightedAssignment->parent) {
                $nextEventModule = $highlightedAssignment->parent->children
                    ->first(fn (ELearningAssignment $sibling): bool => (int) $sibling->id !== (int) $highlightedAssignment->id
                        && $sibling->assignable_type === \App\Models\ELearning\ELearningModule::class
                        && $sibling->status !== 'passed');
            }
        }

        $canVerify = $user->hasRole('superadmin')
            || $this->permissions->isHr($user)
            || $user->hasAnyRole(array_merge(ELearningPermissionService::TOP_LEADERSHIP_ROLES, ['kadiv', 'korwil']));

        return view('e-learning.certificates.index', compact(
            'assignments',
            'canVerify',
            'highlightId',
            'highlightedAssignment',
            'nextEventModule'
        ));
    }

    public function download(Request $request, ELearningAssignment $assignment)
    {
        $viewer = $request->user();
        $isParticipant = $assignment->user_id !== null && (int) $assignment->user_id === (int) $viewer->id;
        $isAuthorizedSupervisor = $viewer->hasRole('superadmin')
            || $this->permissions->isHr($viewer)
            || $this->permissions->canGradeAssignment($viewer, $assignment);
        abort_unless($isParticipant || $isAuthorizedSupervisor, 403);
        abort_unless($assignment->status === 'passed' && $assignment->certificate_code, 404);

        $certificate = $this->certificateData->forAssignment($assignment);
        $pdf = Pdf::loadView('e-learning.certificates.pdf', $certificate)
            ->setPaper('a4', 'landscape');

        return $pdf->download('sertifikat-'.$assignment->certificate_code.'.pdf');
    }

    public function verify(Request $request)
    {
        $user = $request->user();
        abort_unless(
            $user->hasRole('superadmin')
                || $this->permissions->isHr($user)
                || $user->hasAnyRole(array_merge(ELearningPermissionService::TOP_LEADERSHIP_ROLES, ['kadiv', 'korwil'])),
            403
        );

        $assignment = null;
        $details = null;
        $searched = false;
        $code = trim((string) $request->query('certificate_code', ''));
        if ($code !== '') {
            $searched = true;
            $assignment = ELearningAssignment::query()
                ->where('certificate_code', $code)
                ->where('status', 'passed')
                ->with(['assignable', 'parent.assignable', 'assignedBy'])
                ->first();
            if ($assignment) {
                $details = $this->certificateData->forAssignment($assignment);
            }
        }

        return view('e-learning.certificates.verify', compact('code', 'searched', 'assignment', 'details'));
    }

}
