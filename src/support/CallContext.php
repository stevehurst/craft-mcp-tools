<?php

namespace foundbrand\mcptools\support;

use craft\elements\User;

/**
 * Who is calling the current MCP tool. Craft's MCP server authenticates the
 * request (OAuth over HTTP, --user over stdio) and sets the user identity, so
 * this reads from there.
 */
final class CallContext
{
    public static function user(): ?User
    {
        $user = \Craft::$app->getUser()->getIdentity();

        return $user instanceof User ? $user : null;
    }

    public static function userId(): ?int
    {
        return self::user()?->id;
    }

    public static function transport(): string
    {
        return \Craft::$app->getRequest()->getIsConsoleRequest() ? 'stdio' : 'http';
    }
}
