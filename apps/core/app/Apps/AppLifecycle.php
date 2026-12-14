<?php

namespace App\Apps;

use App\Security\AccessPolicy;
use App\Security\PrivilegedMfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;

final class AppLifecycle
{
    public function __construct(private InstalledApps $installed, private Authorization $authorization, private MutationRecorder $recorder) {}

    /** @return list<array{id:string,name:string,version:string,activationVersion:int,installed:bool,enabled:bool,entitled:bool,entitlementSource:?string}> */
    public function listing(ExecutionContext $context): array
    {
        $this->authorization->require($context, 'core', 'core.apps.read');
        $items = [];
        foreach ($this->installed->all() as $app) {
            $activation = DB::table('organisation_apps')->where('organisation_id', $context->organisationId)->where('app_id', $app->id)->first();
            $items[] = [
                'id' => $app->id, 'name' => $app->displayName(), 'version' => $app->version, 'installed' => true,
                'enabled' => (bool) ($activation->enabled ?? false), 'activationVersion' => (int) ($activation->version ?? 0),
                'entitled' => app(AccessPolicy::class)->allows($context->organisationId, $app->id),
                'entitlementSource' => app(AccessPolicy::class)->source($context->organisationId, $app->id),
            ];
        }

        return $items;
    }

    public function setEnabled(ExecutionContext $context, string $appId, bool $enabled, int $expectedVersion, ?Request $request = null): void
    {
        $this->authorization->require($context, 'core', 'core.apps.manage');
        abort_unless($this->installed->has($appId), 404);
        DB::transaction(function () use ($context, $appId, $enabled, $expectedVersion, $request): void {
            DB::table('organisations')->where('id', $context->organisationId)->lockForUpdate()->first();
            $this->authorization->require($context, 'core', 'core.apps.manage');
            app(PrivilegedMfa::class)->requireCurrent($context, $request);
            if ($enabled) {
                abort_unless(app(AccessPolicy::class)->allows($context->organisationId, $appId), 403);
                $this->installed->requireDependencies($context->organisationId, $appId);
            }
            $current = DB::table('organisation_apps')->where('organisation_id', $context->organisationId)->where('app_id', $appId)->first();
            if ($expectedVersion < 0 || $expectedVersion !== (int) ($current->version ?? 0)) {
                if ($request !== null && ! $request->expectsJson()) {
                    throw ValidationException::withMessages(['activationVersion' => 'De appstatus is intussen gewijzigd. Vernieuw deze pagina en probeer opnieuw.']);
                }
                abort(409, 'app_activation_version_conflict');
            }
            if ($current !== null && (bool) $current->enabled === $enabled) {
                return;
            }
            $version = $current === null ? 1 : (int) $current->version + 1;
            DB::table('organisation_apps')->updateOrInsert(['organisation_id' => $context->organisationId, 'app_id' => $appId], ['enabled' => $enabled, 'version' => $version, 'created_at' => $current->created_at ?? now(), 'updated_at' => now()]);
            $this->recorder->record($context, 'core.apps.activation_changed', $context->organisationId, $version, ['app_activation']);
        });
    }
}
