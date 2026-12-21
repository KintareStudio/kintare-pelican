<?php

namespace KintareStudio\KintarePelican\Http\Controllers;

use App\Enums\NodeJwtScope;
use App\Repositories\Daemon\DaemonFileRepository;
use App\Services\Nodes\NodeJWTService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;

class FileController extends Controller
{
    public function __construct(
        private readonly DaemonFileRepository $daemonFileRepository,
    ) {}

    public function list(Request $request, string $serverKey): JsonResponse
    {
        $server = ServerController::resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $directory = (string) $request->query('directory', '/');
        $entries = $this->daemonFileRepository->setServer($server)->getDirectory($directory);

        return new JsonResponse([
            'directory' => $directory,
            'files' => $entries,
        ]);
    }

    public function contents(Request $request, string $serverKey): JsonResponse
    {
        $server = ServerController::resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'file' => ['required', 'string'],
        ]);

        $content = $this->daemonFileRepository
            ->setServer($server)
            ->getContent($validated['file'], 5 * 1024 * 1024);

        return new JsonResponse([
            'file' => $validated['file'],
            'content' => $content,
        ]);
    }

    public function write(Request $request, string $serverKey): JsonResponse
    {
        $server = ServerController::resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'file' => ['required', 'string'],
            'content' => ['required', 'string'],
        ]);

        $this->daemonFileRepository
            ->setServer($server)
            ->putContent($validated['file'], $validated['content']);

        return new JsonResponse([
            'written' => true,
            'file' => $validated['file'],
        ]);
    }

    public function downloadUrl(Request $request, string $serverKey, NodeJWTService $jwtService): JsonResponse
    {
        $file = $request->validate(['file' => ['required', 'string']])['file'];

        return $this->transferUrl($serverKey, $jwtService, NodeJwtScope::FileDownload, 'download', ['file_path' => $file]);
    }

    public function uploadUrl(string $serverKey, NodeJWTService $jwtService): JsonResponse
    {
        return $this->transferUrl($serverKey, $jwtService, NodeJwtScope::FileUpload, 'upload');
    }

    private function transferUrl(
        string $serverKey,
        NodeJWTService $jwtService,
        NodeJwtScope $scope,
        string $action,
        array $claims = [],
    ): JsonResponse {
        $server = ServerController::resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found'], Response::HTTP_NOT_FOUND);
        }
        $token = $jwtService
            ->setExpiresAt(CarbonImmutable::now()->addMinutes(15))
            ->setScopes($scope)
            ->setUser($server->user)
            ->setClaims(['server_uuid' => $server->uuid] + $claims)
            ->handle($server->node, $server->owner_id . $server->uuid);

        return new JsonResponse(['url' => $server->node->getConnectionAddress() . '/' . $action . '/file?token=' . $token->toString()]);
    }

    public function upload(Request $request, string $serverKey): JsonResponse
    {
        $server = ServerController::resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'file' => ['required', 'string'],
            'content_base64' => ['required', 'string'],
        ]);

        $bytes = base64_decode($validated['content_base64'], true);
        if ($bytes === false || strlen($bytes) > 5 * 1024 * 1024) {
            return new JsonResponse(['error' => 'invalid_content', 'message' => 'content_base64 must be valid base64 of at most 5 MiB.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->daemonFileRepository
            ->setServer($server)
            ->putContent($validated['file'], $bytes);

        return new JsonResponse([
            'written' => true,
            'file' => $validated['file'],
            'size' => strlen($bytes),
        ]);
    }

    public function delete(Request $request, string $serverKey): JsonResponse
    {
        $server = ServerController::resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'root' => ['sometimes', 'string'],
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['string'],
        ]);

        $this->daemonFileRepository
            ->setServer($server)
            ->deleteFiles($validated['root'] ?? '/', $validated['files']);

        return new JsonResponse(['deleted' => true]);
    }

    public function pull(Request $request, string $serverKey): JsonResponse
    {
        $server = ServerController::resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'url' => ['required', 'url'],
            'directory' => ['sometimes', 'string'],
            'filename' => ['sometimes', 'nullable', 'string'],
            'foreground' => ['sometimes', 'boolean'],
        ]);

        $this->daemonFileRepository
            ->setServer($server)
            ->pull($validated['url'], $validated['directory'] ?? '/', [
                'filename' => $validated['filename'] ?? null,
                'foreground' => $validated['foreground'] ?? true,
            ]);

        return new JsonResponse(['pulled' => true]);
    }

    public function compress(Request $request, string $serverKey): JsonResponse
    {
        $server = ServerController::resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'root' => ['sometimes', 'string'],
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['string'],
            'name' => ['sometimes', 'nullable', 'string'],
            'extension' => ['sometimes', 'nullable', 'string'],
        ]);

        $archive = $this->daemonFileRepository
            ->setServer($server)
            ->compressFiles(
                $validated['root'] ?? '/',
                $validated['files'],
                $validated['name'] ?? null,
                $validated['extension'] ?? null
            );

        return new JsonResponse(['archive' => $archive]);
    }

    public function decompress(Request $request, string $serverKey): JsonResponse
    {
        $server = ServerController::resolveServer($serverKey);
        if (!$server) {
            return new JsonResponse(['error' => 'server_not_found', 'message' => 'Pelican server not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'root' => ['sometimes', 'string'],
            'file' => ['required', 'string'],
        ]);

        $this->daemonFileRepository
            ->setServer($server)
            ->decompressFile($validated['root'] ?? '/', $validated['file']);

        return new JsonResponse(['decompressed' => true]);
    }
}
