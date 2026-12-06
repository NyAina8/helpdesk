<?php

declare(strict_types=1);

namespace App\Utils;

use flight\Session;

class Feedback
{
    public function __construct(private Session $session) {}

    public function success(string $message): void
    {
        $messages = $this->pull();
        $messages[] = ['type' => 'success', 'message' => $message];
        $this->session->set('feedback_messages', array_slice($messages, -5));
    }

    /** @return list<array{type:string,message:string}> */
    public function pull(): array
    {
        $stored = $this->session->get('feedback_messages');
        $this->session->delete('feedback_messages');
        $messages = [];
        if (is_array($stored)) {
            foreach ($stored as $message) {
                if (is_array($message) && ($message['type'] ?? '') === 'success' && is_string($message['message'] ?? null)) {
                    $messages[] = ['type' => 'success', 'message' => $message['message']];
                }
            }
        }
        return $messages;
    }
}
