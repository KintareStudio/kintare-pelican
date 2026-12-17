<?php

namespace KintareStudio\KintarePelican\Http\Controllers;

use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use KintareStudio\KintarePelican\Models\KintareUserLink;

class SubuserController extends Controller
{
    /**
     * Curated permission catalog & presets mapped to Pelican's native permission strings.
     *
     * @var array<string, list<string>>
     */
    public const PRESETS = [
        'manager' => [
            'websocket.connect',
            'control.console',
            'control.start',
            'control.stop',
            'control.restart',
            'file.create',
            'file.read',
            'file.read-content',
            'file.update',
            'file.delete',
            'file.archive',
            'file.sftp',
            'backup.create',
            'backup.read',
            'backup.delete',
            'backup.download',
            'backup.restore',
            'startup.read',
            'startup.update',
            'settings.rename',
            'settings.reinstall',
            'allocation.read',
            'schedule.create',
            'schedule.read',
            'schedule.update',
            'schedule.delete',
            'activity.read',
        ],
        'operator' => [
            'websocket.connect',
            'control.console',
            'control.start',
            'control.stop',
            'control.restart',
            'file.read',
            'file.read-content',
            'backup.read',
            'backup.create',
            'activity.read',
        ],
        'console' => [
            'websocket.connect',
            'control.console',
            'control.start',
            'control.stop',
            'control.restart',
        ],
        'files' => [
            'file.create',
            'file.read',
            'file.read-content',
            'file.update',
            'file.delete',
            'file.archive',
            'file.sftp',
            'backup.create',
            'backup.read',
            'backup.download',
            'backup.restore',
        ],
        'viewer' => [
            'websocket.connect',
            'file.read',
            'backup.read',
            'activity.read',
        ],
    ];

    /**
     * List all Pelican users linked to Kintare accounts.
     */
    public function links(): JsonResponse
    {
        $links = KintareUserLink::query()
            ->with('user')
            ->orderByDesc('linked_at')
            ->get()
            ->map(fn (KintareUserLink $link): array => [
                'pelican_user_id' => $link->user_id,
                'pelican_username' => $link->user?->username,
                'pelican_email' => $link->user?->email,
                'kintare_user_id' => $link->kintare_user_id,
                'kintare_username' => $link->kintare_username,
                'kintare_email' => $link->kintare_email,
                'is_kintare_admin' => (bool) $link->is_kintare_admin,
                'linked_at' => $link->linked_at?->toIso8601String(),
            ])
            ->values();

        return response()->json(['links' => $links]);
    }

    /**
     * List subusers on a server alongside their Kintare user link and permissions.
     */
    public function index(string $serverIdentifier): JsonResponse
    {
        $server = $this->resolveServer($serverIdentifier);

        return response()->json([
            'server_id' => $server->id,
            'identifier' => $server->uuid_short,
            'subusers' => $this->serializeSubusers($server),
            'presets' => self::PRESETS,
            'available_permissions' => $this->availablePermissions(),
        ]);
    }

    /**
     * Add or update a subuser's permissions on a server by kintare_user_id or email.
     */
    public function upsert(Request $request, string $serverIdentifier): JsonResponse
    {
        $server = $this->resolveServer($serverIdentifier);
        $validated = $request->validate([
            'kintare_user_id' => ['nullable', 'string', 'max:128'],
            'email' => ['nullable', 'email', 'max:255'],
            'preset' => ['nullable', 'string', 'in:manager,operator,console,files,viewer'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'max:64'],
        ]);

        $user = $this->resolveUser(
            $validated['kintare_user_id'] ?? null,
            $validated['email'] ?? null
        );
        if ($user === null) {
            return response()->json([
                'error' => 'user_not_linked',
                'message' => 'No Pelican user found for the given Kintare user ID or email. Ask the user to sign in to Pelican with Kintare first.',
            ], 404);
        }

        if ($server->owner_id === $user->id) {
            return response()->json([
                'error' => 'is_server_owner',
                'message' => 'This user is already the primary owner of the server.',
            ], 422);
        }

        $permissions = $validated['permissions'] ?? null;
        if (($permissions === null || $permissions === []) && !empty($validated['preset'])) {
            $permissions = self::PRESETS[$validated['preset']];
        }
        if (!is_array($permissions) || $permissions === []) {
            return response()->json([
                'error' => 'permissions_required',
                'message' => 'Provide at least one permission or a valid preset.',
            ], 422);
        }

        $allowed = array_flip($this->availablePermissions());
        $clean = array_values(array_unique(array_filter(
            $permissions,
            static fn ($p): bool => is_string($p) && isset($allowed[$p])
        )));

        if ($clean === []) {
            return response()->json([
                'error' => 'invalid_permissions',
                'message' => 'None of the requested permissions are valid.',
            ], 422);
        }

        Subuser::query()->updateOrCreate(
            [
                'server_id' => $server->id,
                'user_id' => $user->id,
            ],
            [
                'permissions' => $clean,
            ]
        );

        return response()->json([
            'server_id' => $server->id,
            'subusers' => $this->serializeSubusers($server),
        ]);
    }

    /**
     * Remove a subuser from a server by kintare_user_id, pelican user_id, or email.
     */
    public function destroy(string $serverIdentifier, string $target): JsonResponse
    {
        $server = $this->resolveServer($serverIdentifier);

        $user = KintareUserLink::query()->where('kintare_user_id', $target)->first()?->user;
        if ($user === null && ctype_digit($target)) {
            $user = User::query()->find((int) $target);
        }
        if ($user === null && str_contains($target, '@')) {
            $user = User::query()->where('email', strtolower($target))->first();
        }

        if ($user !== null) {
            Subuser::query()
                ->where('server_id', $server->id)
                ->where('user_id', $user->id)
                ->delete();
        }

        return response()->json([
            'server_id' => $server->id,
            'subusers' => $this->serializeSubusers($server),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function serializeSubusers(Server $server): array
    {
        $subusers = Subuser::query()
            ->where('server_id', $server->id)
            ->with('user')
            ->get();

        $userIds = $subusers->pluck('user_id')->all();
        $links = KintareUserLink::query()
            ->whereIn('user_id', $userIds)
            ->get()
            ->keyBy('user_id');

        return $subusers->map(function (Subuser $subuser) use ($links): array {
            $link = $links->get($subuser->user_id);

            return [
                'id' => $subuser->id,
                'pelican_user_id' => $subuser->user_id,
                'username' => $subuser->user?->username,
                'email' => $subuser->user?->email,
                'kintare_user_id' => $link?->kintare_user_id,
                'kintare_username' => $link?->kintare_username,
                'is_kintare_admin' => (bool) ($link?->is_kintare_admin ?? false),
                'permissions' => is_array($subuser->permissions) ? array_values($subuser->permissions) : [],
            ];
        })->values()->all();
    }

    private function resolveServer(string $identifier): Server
    {
        $query = Server::query()
            ->where('uuid_short', $identifier)
            ->orWhere('uuid', $identifier)
            ->orWhere('external_id', $identifier);

        if (ctype_digit($identifier)) {
            $query->orWhere('id', (int) $identifier);
        }

        return $query->firstOrFail();
    }

    private function resolveUser(?string $kintareUserId, ?string $email): ?User
    {
        if ($kintareUserId !== null && trim($kintareUserId) !== '') {
            $linked = KintareUserLink::query()
                ->where('kintare_user_id', trim($kintareUserId))
                ->first()?->user;
            if ($linked !== null) {
                return $linked;
            }
        }

        if ($email !== null && trim($email) !== '') {
            return User::query()->where('email', strtolower(trim($email)))->first();
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function availablePermissions(): array
    {
        return array_values(array_unique(array_merge(
            self::PRESETS['manager'],
            [
                'user.create',
                'user.read',
                'user.update',
                'user.delete',
                'database.create',
                'database.read',
                'database.update',
                'database.delete',
                'database.view_password',
                'allocation.create',
                'allocation.update',
                'allocation.delete',
                'startup.docker-image',
            ]
        )));
    }
}
