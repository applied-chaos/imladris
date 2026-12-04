<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\UploadPolicyData;
use App\Evidence\UploadPath;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;

final class UploadPolicyController extends Controller
{
    /**
     * Which upload path to use for a file of this size: through the app (`inline`) or straight to S3 (`multipart`).
     */
    #[Response(200, 'The path for this size and the threshold between them', type: 'UploadPolicyData')]
    public function __invoke(Request $request): UploadPolicyData
    {
        $request->validate(['size_bytes' => ['required', 'integer', 'min:0']]);

        return new UploadPolicyData(UploadPath::forSize($request->integer('size_bytes')), UploadPath::threshold());
    }
}
