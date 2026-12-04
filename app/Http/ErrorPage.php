<?php

declare(strict_types=1);

namespace App\Http;

enum ErrorPage
{
    case Unauthorised;
    case Forbidden;
    case NotFound;
    case MethodNotAllowed;
    case Expired;
    case Locked;
    case TooManyRequests;
    case ClientError;
    case ServerError;
    case Unavailable;

    public static function for(int $status): self
    {
        return match ($status) {
            401 => self::Unauthorised,
            403 => self::Forbidden,
            404 => self::NotFound,
            405 => self::MethodNotAllowed,
            419 => self::Expired,
            423 => self::Locked,
            429 => self::TooManyRequests,
            503 => self::Unavailable,
            default => $status >= 500 ? self::ServerError : self::ClientError,
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::Unauthorised => 'Sign in required',
            self::Forbidden => 'Not allowed',
            self::NotFound => 'Page not found',
            self::MethodNotAllowed => 'Not supported',
            self::Expired => 'Page expired',
            self::Locked => 'Read-only',
            self::TooManyRequests => 'Too many requests',
            self::ClientError => 'Request not understood',
            self::ServerError => 'Something went wrong',
            self::Unavailable => 'Temporarily unavailable',
        };
    }

    public function message(): string
    {
        return match ($this) {
            self::Unauthorised => 'Sign in to see this page.',
            self::Forbidden => 'Your role does not allow this. Ask a Lead of the Incident if you need access.',
            self::NotFound => 'This page does not exist, or you are not a member of the Incident it belongs to.',
            self::MethodNotAllowed => 'This page does not accept that kind of request.',
            self::Expired => 'Your session timed out before the form was sent. Go back, reload the page and try again.',
            self::Locked => 'This Incident is closed, so nothing in it can change. A Lead can reopen it.',
            self::TooManyRequests => 'Wait a moment, then try again.',
            self::ClientError => 'The request could not be handled. Go back and try again.',
            self::ServerError => 'An unexpected error stopped this page. It has been logged; try again, and tell an administrator if it keeps happening.',
            self::Unavailable => 'imladris is down for maintenance, or cannot reach a service it needs. Try again in a few minutes.',
        };
    }
}
