<?php
declare(strict_types=1);

namespace App\Http;

final class Response
{
    public function __construct(
        public int $status = 200,
        public array $headers = ["Content-Type" => "text/plain; charset=utf-8"],
        public string $body = ""
    ) {}

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $k => $v) {
            header($k . ": " . $v);
        }
        echo $this->body;
    }
}
