<?php

declare(strict_types=1);

namespace App\Http\Requests\Apps;

use App\Data\Apps\AppManifestData;
use App\Data\Apps\AppRoleHolderData;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /_api/roles/assign and /_api/roles/revoke from the SDK's pb.roles (ADR 0013).
 */
final class AppRoleRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', 'string', 'max:'.AppManifestData::MAX_ROLE_NAME],
            'email' => ['nullable', 'required_without:groupId', 'prohibits:groupId', 'string', 'max:255'],
            'groupId' => ['nullable', 'integer'],
        ];
    }

    public function role(): string
    {
        return $this->string('role')->toString();
    }

    public function holder(): AppRoleHolderData
    {
        return $this->filled('email')
            ? AppRoleHolderData::email($this->string('email')->toString())
            : AppRoleHolderData::group($this->integer('groupId'));
    }
}
