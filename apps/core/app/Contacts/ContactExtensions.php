<?php

namespace App\Contacts;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ContactRef;
use Kampilo\Contracts\ExecutionContext;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ContactExtensions
{
    public function __construct(private ContactExtensionsRegistry $registry, private Authorization $authorization) {}

    /** @return list<array<string,mixed>> */
    public function listing(ExecutionContext $context, string $contactId, bool $api = false): array
    {
        $this->authorization->require($context, 'core', 'core.contacts.view');
        $contact = $this->contact($context, $contactId);
        $result = [];
        foreach ($this->registry->all() as $entry) {
            $definition = $entry['definition'];
            if (! in_array($contact->kind, $definition->kinds, true) || ! $this->authorization->allows($context, $definition->appId, $definition->permission)) {
                continue;
            }
            $base = ($api ? '/api/v1' : '').'/organisations/'.$context->organisationId.'/'.($api ? 'contact-catalog' : 'contacts').'/'.$contactId;
            $result[] = ['id' => $definition->id, 'appId' => $definition->appId, 'label' => $definition->label, 'icon' => $definition->icon, 'kinds' => $definition->kinds,
                'component' => $definition->component, 'order' => $definition->order, 'dataUrl' => $base.'/extensions/'.$definition->id];
        }

        return $result;
    }

    /** @return array<string,mixed> */
    public function read(ExecutionContext $context, string $contactId, string $extensionId): array
    {
        $this->authorization->require($context, 'core', 'core.contacts.view');
        $contact = $this->contact($context, $contactId);
        $entry = $this->registry->find($extensionId);
        abort_unless($entry !== null && in_array($contact->kind, $entry['definition']->kinds, true), 404);
        $definition = $entry['definition'];
        $this->authorization->require($context, $definition->appId, $definition->permission);
        try {
            $result = $entry['provider']->read($context, $contact);
            $base = str_replace('{organisation}', $context->organisationId, $entry['app']->navigationPath);
            if ($result->href !== null) {
                $url = parse_url($result->href);
                $path = is_array($url) ? ($url['path'] ?? '') : '';
                abort_unless($base !== '' && str_starts_with($base, '/organisations/'.$context->organisationId.'/')
                    && ! isset($url['host']) && ! isset($url['scheme']) && ! preg_match('#(?:^|/)\.\.?(?:/|$)|%|\\\\#', $path)
                    && ($path === $base || str_starts_with($path, $base.'/')), 503, 'contact_extension_unavailable');
            }

            return ['extensionId' => $definition->id, 'contactId' => $contactId, 'count' => $result->count, 'href' => $result->href, 'data' => (object) $result->data];
        } catch (HttpExceptionInterface $error) {
            if (in_array($error->getStatusCode(), [401, 403, 404, 409], true)) {
                throw $error;
            }
            abort(503, 'contact_extension_unavailable');
        } catch (Throwable) {
            abort(503, 'contact_extension_unavailable');
        }
    }

    private function contact(ExecutionContext $context, string $id): ContactRef
    {
        abort_unless(Str::isUuid($id), 422);
        $row = DB::table('contacts as c')->join('contact_profiles as p', fn ($join) => $join->on('p.organisation_id', '=', 'c.organisation_id')->on('p.contact_id', '=', 'c.id'))
            ->where('c.organisation_id', $context->organisationId)->where('c.public_id', $id)->whereNull('p.archived_at')
            ->first(['c.public_id', 'c.first_name', 'c.last_name', 'p.kind', 'p.name']);
        abort_unless($row !== null && in_array($row->kind, ['person', 'company', 'branch'], true), 404);

        return new ContactRef($row->public_id, $context->organisationId, $row->first_name ?? '', $row->last_name ?? '', $row->kind, $row->kind === 'person' ? trim(($row->first_name ?? '').' '.($row->last_name ?? '')) : $row->name);
    }
}
