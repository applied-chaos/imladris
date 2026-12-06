<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\MarkdownPreviewData;
use App\Http\Requests\MarkdownPreviewRequest;
use App\Text\Markdown;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

final class MarkdownPreviewController extends Controller
{
    /**
     * Renders markdown to safe HTML for a Write/Preview toggle. Nothing is stored.
     */
    #[Response(200, 'The rendered HTML', type: 'MarkdownPreviewData')]
    public function __invoke(MarkdownPreviewRequest $request): JsonResponse
    {
        $text = $request->validated('text');

        return response()->json(new MarkdownPreviewData(Markdown::toHtml(is_string($text) ? $text : '')));
    }
}
