<?php

namespace App\Services;

use App\Models\ReceiptTemplate;
use App\Models\User;
use App\Support\ActorAuthorization;
use App\Support\AuditReason;
use App\Support\ReceiptTemplateData;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ReceiptTemplateService
{
    public function update(User $actor, array $input): void
    {
        $data = Validator::make(AuditReason::normalize($input), ReceiptTemplateData::rules())->validate();
        ReceiptTemplateData::validateBody($data['body']);
        DB::transaction(function () use ($actor, $data) {
            $actor = ActorAuthorization::lock($actor);
            if (! $actor->is_active || ! $actor->is_superadmin) throw new AuthorizationException;
            $template = ReceiptTemplate::query()->lockForUpdate()->findOrFail(1);
            if ($template->revision !== (int) $data['revision']) throw ValidationException::withMessages(['revision' => 'Template sudah diubah. Muat ulang sebelum menyimpan.']);
            $before = $template->snapshot();
            $template->fill(array_diff_key($data, array_flip(['revision', 'reason'])));
            foreach (['store_address', 'store_phone', 'footer'] as $key) $template->{$key} = $data[$key] ?? '';
            if (! $template->isDirty()) return;
            $template->revision++;
            $template->save();
            $template->histories()->create(['actor_id' => $actor->id, 'actor_snapshot' => $actor->only(['ulid', 'name', 'username']), 'action' => 'updated', 'before' => $before, 'after' => $template->snapshot(), 'reason' => ($data['reason'] ?? null)]);
        }, 3);
    }
}
