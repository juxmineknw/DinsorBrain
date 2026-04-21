<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\AIService;

class AIController extends Controller
{
    protected $aiService;

    public function __construct(AIService $aiService)
    {
        $this->aiService = $aiService;
    }

    /**
     * Repurpose document content for social media.
     */
    public function repurpose(Request $request)
    {
        $request->validate([
            'content' => 'required|string',
            'platform' => 'required|string|in:facebook,instagram,twitter,linkedin',
        ]);

        try {
            $result = $this->aiService->repurposeContent(
                $request->input('content'),
                $request->input('platform')
            );

            return response()->json($result);
        } catch (\Exception $e) {
            return response()->json(['error' => 'AI processing failed: ' . $e->getMessage()], 500);
        }
    }
}
