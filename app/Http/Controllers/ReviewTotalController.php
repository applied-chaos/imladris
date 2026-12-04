<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ReviewTotalData;
use App\Review\Reviews;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;

final class ReviewTotalController extends Controller
{
    /**
     * Proposed claims waiting across every open Incident where the caller is an Analyst or Lead and a person (zero for Agents). One grouped query per record kind, not one per Incident.
     */
    #[Response(200, 'The cross-Incident review count', type: 'ReviewTotalData')]
    public function __invoke(Request $request, Reviews $reviews): ReviewTotalData
    {
        return new ReviewTotalData($reviews->reviewableCount($this->principal($request)));
    }
}
