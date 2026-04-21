<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use App\Models\ChatHistory;
use App\Models\Document;
use App\Models\Collection;
use App\Models\Speaker;
use App\Models\Hotel;
use App\Models\CreativeAsset;
use App\Models\Post;

class AIChatController extends Controller
{
    /**
     * Send a message and get AI response.
     */
    public function chat(Request $request)
    {
        $request->validate([
            'message' => 'required|string|max:2000',
            'chat_id' => 'nullable|integer',
            'search_internal' => 'nullable|boolean',
        ]);

        $user = Auth::user();
        $userMessage = $request->input('message');
        $chatId = $request->input('chat_id');
        $searchInternal = $request->input('search_internal', true);

        // 1. Search internal data for context (if enabled)
        $internalResults = $searchInternal ? $this->searchInternal($userMessage, $user) : [];

        // 2. Build context from internal results
        $contextText = $this->buildContext($internalResults);

        // 3. Load conversation history if continuing a chat
        $conversationHistory = [];
        $chatHistory = null;

        if ($chatId) {
            $chatHistory = ChatHistory::where('id', $chatId)
                ->where('user_id', $user->id)
                ->first();

            if ($chatHistory) {
                $conversationHistory = $chatHistory->messages ?? [];
            }
        }

        // 4. Call Gemini API
        $aiResponse = $this->callGemini($userMessage, $contextText, $conversationHistory);

        // 5. Save to chat history
        $newMessages = $conversationHistory;
        $newMessages[] = [
            'role' => 'user',
            'content' => $userMessage,
            'timestamp' => now()->toISOString(),
        ];
        $newMessages[] = [
            'role' => 'assistant',
            'content' => $aiResponse,
            'sources' => $internalResults,
            'timestamp' => now()->toISOString(),
        ];

        if ($chatHistory) {
            $chatHistory->update(['messages' => $newMessages]);
        } else {
            // Auto-generate title from first message
            $title = Str::limit($userMessage, 50);
            $chatHistory = ChatHistory::create([
                'user_id' => $user->id,
                'title' => $title,
                'messages' => $newMessages,
            ]);
        }

        return response()->json([
            'chat_id' => $chatHistory->id,
            'message' => $aiResponse,
            'sources' => $internalResults,
        ]);
    }

    /**
     * Get chat history list for current user.
     */
    public function history(Request $request)
    {
        $user = Auth::user();

        $chats = ChatHistory::where('user_id', $user->id)
            ->orderBy('updated_at', 'desc')
            ->select('id', 'title', 'updated_at', 'created_at')
            ->limit(50)
            ->get();

        return response()->json($chats);
    }

    /**
     * Get a specific chat session.
     */
    public function show($id)
    {
        $user = Auth::user();

        $chat = ChatHistory::where('id', $id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        return response()->json($chat);
    }

    /**
     * Delete a chat session.
     */
    public function destroy($id)
    {
        $user = Auth::user();

        $chat = ChatHistory::where('id', $id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $chat->delete();

        return response()->json(['message' => 'Chat deleted']);
    }

    /**
     * Search internal system data with smart content-type detection.
     */
    private function searchInternal(string $query, $user): array
    {
        $results = [];
        $qLower = mb_strtolower($query);

        // Detect content types from natural language
        $wantDocuments = (bool) preg_match('/เอกสาร|document|doc|ไฟล์|file|ล่าสุด|latest|recent|ข้อมูล/iu', $qLower);
        $wantCollections = (bool) preg_match('/คอลเลกชัน|collection|โฟลเดอร์|folder|กลุ่ม/iu', $qLower);
        $wantSpeakers = (bool) preg_match('/วิทยากร|speaker|อาจารย์|ผู้บรรยาย|คน|profile/iu', $qLower);
        $wantHotels = (bool) preg_match('/โรงแรม|hotel|ที่พัก|รีสอร์ท|resort|ห้องพัก|accommodation/iu', $qLower);
        $wantCreative = (bool) preg_match('/ครีเอทีฟ|creative|ดีไซน์|design|กราฟิก|graphic|asset/iu', $qLower);
        $wantAll = !$wantDocuments && !$wantCollections && !$wantSpeakers && !$wantHotels && !$wantCreative;

        // Extract keywords (split by spaces, remove short words and type-indicator words)
        $stopWords = [
            'มี',
            'คน',
            'ไหน',
            'บ้าง',
            'อะไร',
            'ใด',
            'ทั้งหมด',
            'ให้',
            'ดู',
            'หา',
            'ค้นหา',
            'ข้อมูล',
            'เอกสาร',
            'วิทยากร',
            'โรงแรม',
            'ครีเอทีฟ',
            'คอลเลกชัน',
            'ล่าสุด',
            'แนะนำ',
            'สรุป',
            'the',
            'all',
            'show',
            'find',
            'search',
            'list',
            'get',
            'what',
            'which'
        ];

        $keywords = collect(preg_split('/[\s,?!.]+/u', $qLower))
            ->filter(fn($w) => mb_strlen($w) >= 2 && !in_array($w, $stopWords))
            ->values()
            ->toArray();

        $hasKeywords = !empty($keywords);

        // Search Documents
        if ($wantDocuments || $wantAll) {
            try {
                $docQuery = Document::query();

                if ($hasKeywords && !$wantDocuments) {
                    // Keyword search only when not explicitly asking for docs
                    $docQuery->where(function ($q) use ($keywords) {
                        foreach ($keywords as $kw) {
                            $q->orWhereRaw('LOWER(title) LIKE ?', ["%{$kw}%"])
                                ->orWhereRaw('LOWER(content) LIKE ?', ["%{$kw}%"]);
                        }
                    });
                } elseif ($hasKeywords && $wantDocuments) {
                    // User asked for documents + has extra keywords
                    $docQuery->where(function ($q) use ($keywords) {
                        foreach ($keywords as $kw) {
                            $q->orWhereRaw('LOWER(title) LIKE ?', ["%{$kw}%"])
                                ->orWhereRaw('LOWER(content) LIKE ?', ["%{$kw}%"]);
                        }
                    });
                }
                // else: wantDocuments without keywords → get latest docs

                $docQuery->where(function ($q) use ($user) {
                    if ($user->isAdmin())
                        return;
                    $q->where('created_by', $user->id)
                        ->orWhere('is_published', true)
                        ->orWhereIn('global_permission', ['view', 'comment', 'edit']);
                });

                $documents = $docQuery->orderBy('updated_at', 'desc')->limit(5)->get();

                foreach ($documents as $doc) {
                    $snippet = '';
                    if (!empty($doc->content)) {
                        $clean = strip_tags($doc->content);
                        $snippet = Str::limit($clean, 150);
                    }

                    $results[] = [
                        'id' => $doc->id,
                        'title' => $doc->title ?? 'Untitled',
                        'type' => 'document',
                        'snippet' => $snippet,
                        'route' => "/doc/{$doc->id}",
                        'icon' => $doc->icon,
                        'icon_type' => $doc->icon_type,
                        'color' => $doc->color,
                    ];
                }
            } catch (\Exception $e) {
                \Log::warning("AI search documents failed: " . $e->getMessage());
            }
        }

        // Search Collections
        if ($wantCollections || $wantAll) {
            try {
                $colQuery = Collection::query();

                if ($hasKeywords && !$wantCollections) {
                    $colQuery->where(function ($q) use ($keywords) {
                        foreach ($keywords as $kw) {
                            $q->orWhereRaw('LOWER(name) LIKE ?', ["%{$kw}%"]);
                        }
                    });
                }

                $colQuery->where(function ($q) use ($user) {
                    if ($user->isAdmin())
                        return;
                    $q->where('created_by', $user->id)
                        ->orWhere('is_public', true);
                });

                $collections = $colQuery->orderBy('updated_at', 'desc')->limit(3)->get();

                foreach ($collections as $col) {
                    $results[] = [
                        'id' => $col->id,
                        'title' => $col->name,
                        'type' => 'collection',
                        'snippet' => null,
                        'route' => "/collection/{$col->id}",
                        'icon' => $col->icon,
                        'icon_type' => $col->icon_type,
                        'color' => $col->color,
                    ];
                }
            } catch (\Exception $e) {
                \Log::warning("AI search collections failed: " . $e->getMessage());
            }
        }

        // Search Speakers
        if ($wantSpeakers || $wantAll) {
            try {
                $spkQuery = Speaker::query();

                if ($hasKeywords && !$wantSpeakers) {
                    $spkQuery->where(function ($q) use ($keywords) {
                        foreach ($keywords as $kw) {
                            $q->orWhereRaw('LOWER(first_name) LIKE ?', ["%{$kw}%"])
                                ->orWhereRaw('LOWER(last_name) LIKE ?', ["%{$kw}%"])
                                ->orWhereRaw('LOWER(first_name_th) LIKE ?', ["%{$kw}%"])
                                ->orWhereRaw('LOWER(last_name_th) LIKE ?', ["%{$kw}%"])
                                ->orWhereRaw('LOWER(bio) LIKE ?', ["%{$kw}%"])
                                ->orWhereRaw('LOWER(topics) LIKE ?', ["%{$kw}%"]);
                        }
                    });
                }
                // else: wantSpeakers → return all speakers

                $speakers = $spkQuery->limit(5)->get();

                foreach ($speakers as $speaker) {
                    $results[] = [
                        'id' => $speaker->id,
                        'title' => $speaker->name,
                        'type' => 'speaker',
                        'snippet' => Str::limit(strip_tags($speaker->bio), 100),
                        'route' => "/speakers/{$speaker->id}",
                        'avatar' => $speaker->avatar
                            ? (str_starts_with($speaker->avatar, 'http') || str_starts_with($speaker->avatar, '/storage/')
                                ? $speaker->avatar
                                : '/storage/' . $speaker->avatar)
                            : null,
                    ];
                }
            } catch (\Exception $e) {
                \Log::warning("AI search speakers failed: " . $e->getMessage());
            }
        }

        // Search Hotels
        if ($wantHotels || $wantAll) {
            try {
                $hotelQuery = Hotel::query();

                if ($hasKeywords && !$wantHotels) {
                    $hotelQuery->where(function ($q) use ($keywords) {
                        foreach ($keywords as $kw) {
                            $q->orWhereRaw('LOWER(name) LIKE ?', ["%{$kw}%"])
                                ->orWhereRaw('LOWER(name_th) LIKE ?', ["%{$kw}%"])
                                ->orWhereRaw('LOWER(address) LIKE ?', ["%{$kw}%"])
                                ->orWhereRaw('LOWER(province) LIKE ?', ["%{$kw}%"])
                                ->orWhereRaw('LOWER(description) LIKE ?', ["%{$kw}%"]);
                        }
                    });
                }
                // else: wantHotels → return all hotels

                $hotels = $hotelQuery->limit(5)->get();

                foreach ($hotels as $hotel) {
                    $results[] = [
                        'id' => $hotel->id,
                        'title' => $hotel->name,
                        'type' => 'hotel',
                        'snippet' => Str::limit(strip_tags($hotel->description ?? ''), 100),
                        'route' => "/hotels/{$hotel->id}",
                    ];
                }
            } catch (\Exception $e) {
                \Log::warning("AI search hotels failed: " . $e->getMessage());
            }
        }

        // Search Creative Assets
        if ($wantCreative || $wantAll) {
            try {
                $assetQuery = CreativeAsset::query();

                if ($hasKeywords && !$wantCreative) {
                    $assetQuery->where(function ($q) use ($keywords) {
                        foreach ($keywords as $kw) {
                            $q->orWhereRaw('LOWER(name) LIKE ?', ["%{$kw}%"])
                                ->orWhereRaw('LOWER(description) LIKE ?', ["%{$kw}%"]);
                        }
                    });
                }

                $assets = $assetQuery->latest()->limit(3)->get();

                foreach ($assets as $asset) {
                    $results[] = [
                        'id' => $asset->id,
                        'title' => $asset->name,
                        'type' => 'creative',
                        'snippet' => Str::limit(strip_tags($asset->description ?? ''), 80),
                        'route' => "/creative?assetId={$asset->id}",
                    ];
                }
            } catch (\Exception $e) {
                \Log::warning("AI search creative failed: " . $e->getMessage());
            }
        }

        return $results;
    }

    /**
     * Build context text from internal search results.
     */
    private function buildContext(array $results): string
    {
        if (empty($results)) {
            return "";
        }

        $context = "ข้อมูลที่พบในระบบ DinsorBrain:\n\n";

        foreach ($results as $item) {
            $type = match ($item['type']) {
                'document' => '📄 เอกสาร',
                'collection' => '📁 คอลเลกชัน',
                'speaker' => '🎤 วิทยากร',
                'hotel' => '🏨 โรงแรม',
                'creative' => '🎨 ครีเอทีฟ',
                default => '📌 อื่นๆ',
            };

            $context .= "- {$type}: {$item['title']}";
            if (!empty($item['snippet'])) {
                $context .= " — {$item['snippet']}";
            }
            $context .= "\n";
        }

        return $context;
    }

    /**
     * Call Google Gemini API.
     */
    private function callGemini(string $userMessage, string $context, array $conversationHistory): string
    {
        $apiKey = env('GEMINI_API_KEY');

        if (!$apiKey) {
            return "⚠️ ยังไม่ได้ตั้งค่า Gemini API Key กรุณาเพิ่ม GEMINI_API_KEY ใน .env";
        }

        $systemInstruction = "คุณคือ DinsorBrain AI Assistant ผู้ช่วยอัจฉริยะที่สามารถตอบได้ทุกเรื่อง ทั้งคำถามทั่วไป (เช่น วิทยาศาสตร์ ประวัติศาสตร์ เทคโนโลยี คำแนะนำ การเขียนโค้ด ฯลฯ) และค้นหาข้อมูลภายในระบบองค์กร (เอกสาร คอลเลกชัน วิทยากร โรงแรม ครีเอทีฟ) กฎสำคัญ: 1) ถ้าผู้ใช้ถามคำถามทั่วไปที่ไม่เกี่ยวกับระบบ ให้ตอบเหมือน AI assistant ปกติ ไม่ต้องพูดถึงระบบ 2) ถ้าผู้ใช้ถามเกี่ยวกับข้อมูลในระบบ ให้ใช้ข้อมูลจากระบบที่แนบมาในคำตอบ 3) ตอบเป็นภาษาไทยเป็นหลัก ถ้าผู้ใช้ถามเป็นภาษาอังกฤษให้ตอบเป็นภาษาอังกฤษ 4) ตอบให้กระชับ เป็นมิตร และเป็นประโยชน์";

        // Build messages array for Gemini
        $contents = [];

        // Add conversation history
        foreach ($conversationHistory as $msg) {
            $role = $msg['role'] === 'user' ? 'user' : 'model';
            $contents[] = [
                'role' => $role,
                'parts' => [['text' => $msg['content']]],
            ];
        }

        // Add current message with context
        $fullUserMessage = $userMessage;
        if (!empty($context)) {
            $fullUserMessage = "คำถาม: {$userMessage}\n\nข้อมูลจากระบบที่เกี่ยวข้อง:\n{$context}";
        }

        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $fullUserMessage]],
        ];

        try {
            $response = Http::timeout(60)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post("https://generativelanguage.googleapis.com/v1beta/models/gemini-3-flash-preview:generateContent?key={$apiKey}", [
                    'system_instruction' => [
                        'parts' => [['text' => $systemInstruction]],
                    ],
                    'contents' => $contents,
                    'generationConfig' => [
                        'temperature' => 0.7,
                        'maxOutputTokens' => 2048,
                    ],
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;

                if ($text) {
                    return $text;
                }

                return "ไม่สามารถสร้างคำตอบได้ กรุณาลองใหม่อีกครั้ง";
            } else {
                \Log::error("Gemini API error", [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return "เกิดข้อผิดพลาดในการเชื่อมต่อ AI (HTTP {$response->status()}) กรุณาลองใหม่อีกครั้ง";
            }
        } catch (\Exception $e) {
            \Log::error("Gemini API exception: " . $e->getMessage());
            return "เกิดข้อผิดพลาด: " . $e->getMessage();
        }
    }
}
