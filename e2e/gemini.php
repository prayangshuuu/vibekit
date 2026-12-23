<?php

// A stand-in for the Gemini API, so the browser tests never reach the real one. Answers every request the same way.

header('Content-Type: application/json');
echo json_encode([
    'candidates' => [['content' => ['parts' => [['text' => json_encode(['answer' => 'It is a long story.'])]]]]],
    'usageMetadata' => ['promptTokenCount' => 12, 'candidatesTokenCount' => 8],
]);
