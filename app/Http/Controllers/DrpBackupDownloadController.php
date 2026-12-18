<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Authorization\PermissionChecker;
use App\Domain\Operations\Models\BackupLog;
use App\Domain\Operations\Services\BackupExecutionService;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class DrpBackupDownloadController
{
    public function __invoke(Request $request, BackupLog $backup, string $artifact, BackupExecutionService $execution, PermissionChecker $permissions): BinaryFileResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $actor->hasRole('admin') && $permissions->allows($actor, 'backup.view'), 403);
        abort_unless(in_array($artifact, ['database', 'media'], true), 404);

        $alias = $artifact === 'database' ? $backup->database_location_alias : $backup->media_location_alias;
        $fullPath = $execution->artifactFullPath($alias);
        abort_unless($fullPath !== null && is_file($fullPath), 404);

        return response()->download($fullPath, $alias, [
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
