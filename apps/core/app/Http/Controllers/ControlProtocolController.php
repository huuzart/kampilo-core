<?php

namespace App\Http\Controllers;

use App\Domains\DomainManagementGrant;
use App\Domains\DomainRequests;
use App\Identity\Access\IdentityManagementGrant;
use App\Identity\WelcomeResend;
use App\Licensing\VerifiedLicenses;
use App\Organisations\CommandReceipt;
use App\Organisations\ControlOnboarding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Kampilo\Contracts\Licensing\DocumentFailure;

final class ControlProtocolController extends Controller
{
    private function document(Request $request): string
    {
        abort_if(array_diff(array_keys($request->all()), ['document']) !== [], 422, 'protocol_input_invalid');
        $input = $request->validate(['document' => ['required', 'string', 'max:16384']]);

        return $input['document'];
    }

    public function receipt(Request $request, CommandReceipt $receipts): JsonResponse
    {
        try {
            return response()->json($receipts->read($this->document($request)));
        } catch (DocumentFailure $error) {
            abort(403, $error->reason);
        }
    }

    public function provision(Request $request, ControlOnboarding $onboarding): JsonResponse
    {
        try {
            $result = $onboarding->provision($this->document($request));
        } catch (DocumentFailure $error) {
            abort(403, $error->reason);
        }

        return response()->json($result, $result['replayed'] ? 200 : 201);
    }

    public function welcomeStatus(Request $request, CommandReceipt $receipts): JsonResponse
    {
        try {
            return response()->json($receipts->read($this->document($request), includeWelcomeStatus: true));
        } catch (DocumentFailure $error) {
            abort(403, $error->reason);
        }
    }

    public function resend(Request $request, WelcomeResend $resend): JsonResponse
    {
        try {
            $result = $resend->request($this->document($request));
        } catch (DocumentFailure $error) {
            abort(403, $error->reason);
        }

        return response()->json($result, $result['replayed'] ? 200 : 201);
    }

    public function license(Request $request, VerifiedLicenses $licenses): JsonResponse
    {
        try {
            $result = $licenses->receiveFromControl($this->document($request));
        } catch (DocumentFailure $error) {
            abort(403, $error->reason);
        }

        return response()->json($result, $result['replayed'] ? 200 : 201);
    }

    public function domainReport(Request $request, VerifiedLicenses $licenses, DomainRequests $domains): JsonResponse
    {
        try {
            $document = $licenses->verifyForInstalledInstance($this->document($request));
        } catch (DocumentFailure $error) {
            abort(403, $error->reason);
        }
        abort_unless($document['document_type'] === 'domain_report_request', 422, 'protocol_document_type');
        abort_unless(DB::table('organisations')->where('id', $document['organisation_id'])->exists(), 404);

        return response()->json(['request_id' => $document['command_id'], 'instance_id' => $document['instance_id'], 'organisation_id' => $document['organisation_id'], 'generated_at' => now()->toISOString(), 'domains' => $domains->report($document['organisation_id'])]);
    }

    public function identityGrant(Request $request, IdentityManagementGrant $grant): JsonResponse
    {
        try {
            $result = $grant->receive($this->document($request));
        } catch (DocumentFailure $error) {
            abort(403, $error->reason);
        }

        return response()->json($result, $result['replayed'] ? 200 : 201);
    }

    public function domainGrant(Request $request, DomainManagementGrant $grant): JsonResponse
    {
        try {
            $result = $grant->receive($this->document($request));
        } catch (DocumentFailure $error) {
            abort(403, $error->reason);
        }

        return response()->json($result, $result['replayed'] ? 200 : 201);
    }
}
