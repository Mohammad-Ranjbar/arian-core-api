<?php

namespace App\Services\Importer;

use App\Exceptions\GroupPermitErpException;
use App\Imports\BillOfLadingImport;
use App\Models\File;
use App\Services\Erp\RestApi\RestErpJobService;
use Maatwebsite\Excel\Facades\Excel;

class ImportBillOfLadingService extends BaseImporterService
{
    public function import($jobId, File $file): void
    {
        $data = [
            'id' => $jobId,
            'user_id' => $file->getAttribute('user_id'),
            'total' => 0,
            'done' => 0,
            'success' => 0,
            'error' => 0,
        ];

        try {
            Excel::import(new BillOfLadingImport($data), storage_path('app/public/'.$file->getAttribute('path')));
        } catch (GroupPermitErpException $exception) {
            resolve(RestErpJobService::class)->preserveGroupFailure($exception);

            throw $exception;
        }
    }
}
