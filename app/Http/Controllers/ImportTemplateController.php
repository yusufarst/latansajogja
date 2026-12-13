<?php

namespace App\Http\Controllers;

use App\Domain\Imports\ImportKind;
use App\Domain\Imports\ImportTemplate;
use Illuminate\Http\Response;

/** A-IMP-01 Unduh template: the .xlsx of one kind, built on the fly from fixed text (no stored data in it). */
class ImportTemplateController extends Controller
{
    public function __invoke(string $kind): Response
    {
        $kind = ImportKind::tryFrom($kind) ?? abort(404);

        return response(ImportTemplate::bytes($kind), 200, [
            'Content-Type' => ImportTemplate::CONTENT_TYPE,
            'Content-Disposition' => 'attachment; filename="'.$kind->templateFile().'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
