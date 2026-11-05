<?php

// A tiny stdio MCP server for tests, built on the same SDK the app uses.
require dirname(__DIR__, 2).'/vendor/autoload.php';

use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server;
use Mcp\Server\Transport\StdioTransport;

exit(Server::builder()
    ->setServerInfo('test-server', '1.0.0')
    ->addTool(static fn (string $text): string => strtoupper($text), 'shout', description: 'Upper-cases text')
    ->addTool(static fn (string $name): string => (string) getenv($name), 'env', description: 'Reads an environment variable of the server process')
    ->addTool(static fn (): CallToolResult => CallToolResult::error([new TextContent('boom')]), 'fail', description: 'Always fails')
    ->build()
    ->run(new StdioTransport()));
