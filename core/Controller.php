<?php

declare(strict_types=1);

namespace Core;

/**
 * Base controller providing clean request/response/validation ergonomics.
 */
class Controller {
    protected function request(): Request {
        return App::getInstance()->make(Request::class);
    }

    protected function view(string $view, array $data = [], int $status = 200): Response {
        return Response::view($view, $data, $status);
    }

    protected function json(mixed $data, int $status = 200, array $headers = []): Response {
        return Response::json($data, $status, $headers);
    }

    protected function redirect(string $url, int $status = 302): Response {
        return Response::redirect($url, $status);
    }

    protected function noContent(int $status = 204): Response {
        return Response::noContent($status);
    }

    protected function validate(array $rules, array $messages = []): array {
        return $this->request()->validate($rules, $messages);
    }
}
