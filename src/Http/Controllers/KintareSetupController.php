<?php

namespace KintareStudio\KintarePelican\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use KintareStudio\KintarePelican\Services\ConnectorSetupService;
use KintareStudio\KintarePelican\Services\LokiInstallerService;
use Symfony\Component\HttpFoundation\Response;

class KintareSetupController extends Controller
{
    public function __construct(
        private readonly LokiInstallerService $lokiInstallerService,
        private readonly ConnectorSetupService $connectorSetupService,
    ) {}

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
        ]);

        $result = $this->connectorSetupService->configure(
            $server,
            $validated['mode'] ?? null,
            $validated['port'] ?? null
        );

        return new JsonResponse($result);
    }
}
