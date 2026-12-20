<?php

namespace KintareStudio\KintarePelican\Http\Controllers;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use KintareStudio\KintarePelican\Services\ConnectorSetupService;
use KintareStudio\KintarePelican\Services\ConsoleBridgeService;
use KintareStudio\KintarePelican\Services\WhitelistService;
use KintareStudio\KintarePelican\Services\LokiInstallerService;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class KintareSetupController extends Controller
{
    public function __construct(
        private readonly LokiInstallerService $lokiInstallerService,
        private readonly ConnectorSetupService $connectorSetupService,
        private readonly ConsoleBridgeService $consoleBridgeService,
        private readonly WhitelistService $whitelistService,
    ) {}

    public function whitelist(string $serverKey): JsonResponse
    {
        $server = ServerController::resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        try {
            return new JsonResponse(['whitelist' => $this->whitelistService->read($server)]);
        } catch (RuntimeException $exception) {
            return new JsonResponse(['error' => 'whitelist_read_failed', 'message' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    /**
     * Make whitelist.json match the given players, live through `whitelist add|remove` when the
     * server is running, and report whether the file ended up as requested.
     */
    public function syncWhitelist(Request $request, string $serverKey): JsonResponse
    {
        $server = ServerController::resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'players' => ['present', 'array', 'max:5000'],
            'players.*.name' => ['required', 'string', 'max:32'],
            'players.*.uuid' => ['sometimes', 'nullable', 'string', 'max:36'],
            'enforce' => ['sometimes', 'boolean'],
        ]);

        try {
            $result = $this->whitelistService->sync(
                $server,
                $validated['players'],
                (bool) ($validated['enforce'] ?? true)
            );
        } catch (LockTimeoutException) {
            return new JsonResponse(['error' => 'whitelist_busy'], Response::HTTP_CONFLICT);
        } catch (RuntimeException $exception) {
            return new JsonResponse(['error' => 'whitelist_sync_failed', 'message' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new JsonResponse($result, $result['verified'] ? Response::HTTP_OK : Response::HTTP_CONFLICT);
    }

    public function patchWhitelist(Request $request, string $serverKey): JsonResponse
    {
        $server = ServerController::resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $data = $request->validate([
            'uuid' => ['required', 'string', 'regex:/^(?:[0-9a-f]{32}|[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12})$/iD'],
            'name' => ['required', 'string', 'regex:/^[A-Za-z0-9_]{1,16}$/D'],
            'allowed' => ['required', 'boolean'],
            'manage_capacity' => ['sometimes', 'boolean'],
        ]);

        try {
            $result = $this->whitelistService->patchPlayer(
                $server, $data['uuid'], $data['name'], (bool) $data['allowed'],
                (bool) ($data['manage_capacity'] ?? false),
            );
        } catch (LockTimeoutException) {
            return new JsonResponse(['error' => 'whitelist_busy'], Response::HTTP_CONFLICT);
        } catch (RuntimeException $exception) {
            return new JsonResponse(['error' => 'whitelist_sync_failed', 'message' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new JsonResponse($result, $result['verified'] ? Response::HTTP_OK : Response::HTTP_CONFLICT);
    }

    /**
     * RCON-equivalent: run a console command through Wings and return what it printed.
     * No game-server port is involved.
     */
    public function console(Request $request, string $serverKey): JsonResponse
    {
        $server = ServerController::resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'command' => ['required', 'string', 'max:2048'],
            'wait_ms' => ['sometimes', 'integer', 'min:100', 'max:5000'],
        ]);

        try {
            return new JsonResponse($this->consoleBridgeService->execute(
                $server,
                $validated['command'],
                (int) ($validated['wait_ms'] ?? 800)
            ));
        } catch (RuntimeException $exception) {
            return new JsonResponse(['error' => 'server_not_running', 'message' => $exception->getMessage()], Response::HTTP_CONFLICT);
        }
    }

    public function players(string $serverKey): JsonResponse
    {
        $server = ServerController::resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        try {
            return new JsonResponse($this->consoleBridgeService->players($server));
        } catch (RuntimeException $exception) {
            return new JsonResponse(['error' => 'server_not_running', 'message' => $exception->getMessage()], Response::HTTP_CONFLICT);
        }
    }

    public function installLoki(Request $request, string $serverKey): JsonResponse
    {
        $server = ServerController::resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'metadata_url' => ['sometimes', 'nullable', 'url'],
            'restart_if_running' => ['sometimes', 'boolean'],
        ]);

        $result = $this->lokiInstallerService->install(
            $server,
            $validated['metadata_url'] ?? null,
            (bool) ($validated['restart_if_running'] ?? true)
        );

        return new JsonResponse($result);
    }

    public function configureConnector(Request $request, string $serverKey): JsonResponse
    {
        $server = ServerController::resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'mode' => ['sometimes', 'nullable', 'string', 'in:rcon,management'],
            'port' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:65535'],
            'expose' => ['sometimes', 'boolean'],
        ]);

        $result = $this->connectorSetupService->configure(
            $server,
            $validated['mode'] ?? null,
            $validated['port'] ?? null,
            (bool) ($validated['expose'] ?? false)
        );

        return new JsonResponse($result);
    }
}
