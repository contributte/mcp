# Upgrade Guide

This document provides instructions for upgrading between versions of Contributte MCP.

## Table of Contents

- [Upgrading from 0.2.x to 0.3.x](#upgrading-from-02x-to-03x)

---

## Upgrading from 0.2.x to 0.3.x

### MCP SDK 0.10

This package requires `mcp/sdk` 0.10. Its [changelog](https://github.com/modelcontextprotocol/php-sdk/blob/main/CHANGELOG.md) lists all changes, these affect most applications:

- The attributes moved to the `Mcp\Server\Capability\Attribute` namespace, e.g. `Mcp\Server\Capability\Attribute\McpTool`. The server class is `Mcp\Server\Server`.
- The streamable HTTP transport rejects a request with a cross-origin `Origin` header with `403`, e.g. from a browser-based client like MCP Inspector. Only requests to `localhost` are allowed, as before.
- Sessions are bound to the client that opened them. Sessions stored before the upgrade are rejected with `404`, so clients open a new one.
- Nested objects in tool arguments arrive as `\stdClass` for parameters without a type or typed `mixed` or `object`, `array` parameters still receive arrays. An argument that does not fit its parameter type is answered with error `-32602`.
- A custom transport implements the changed `Mcp\Server\Transport\TransportInterface`, its listeners take the `?string $principal` argument.

### Breaking changes in this package

- `discovery › scanDirs` replaces the default `['.']` now (previously it was merged with it, so the whole `basePath` was always scanned). List all directories you want to scan.
