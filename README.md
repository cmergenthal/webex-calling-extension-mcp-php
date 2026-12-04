# Webex Calling Extension MCP Server in PHP

This project is a plain PHP MCP server that reads users from the Webex People API and returns extension data for Webex Calling users.

It exposes two tools:

- `list_webex_calling_extensions`
- `get_webex_user_extension`

## What it does

- Accepts MCP JSON-RPC requests over HTTP `POST`
- Requires a custom server auth header such as `X-Webex-Extension-MCP-Token: <token>`
- Calls the Webex REST API with a server-side bearer token
- Lists users whose People records include an extension
- Returns a single user's extension by `person_id`, `email`, or `display_name`

## Project structure

- `public/index.php` - HTTP entry point
- `src/McpServer.php` - MCP protocol handling and tool definitions
- `src/TokenServiceClient.php` - Cloud Function token lookup for Webex bearer tokens
- `src/WebexCallingClient.php` - Webex People API lookup and pagination
- `src/HttpJsonClient.php` - small cURL JSON helper
- `src/HeaderBag.php` - custom header reader
- `src/WebexException.php` - domain exception for JSON-RPC errors
- `config.example.php` - optional local config template

## Webex API assumptions

This server is built around the Webex People API and sends `callingData=true` when reading people. Based on the current Webex developer docs, that API requires an administrator-capable token with People read access.

The server looks for an extension in a few common fields returned by Webex:

- top-level `extension`
- top-level `extensionNumber`
- extension-like fields inside `phoneNumbers` or `numbers`

If your tenant returns extension data in a different field, update `extractExtension()` in `src/WebexCallingClient.php`.

## Credentials

You need two different tokens:

1. MCP server token, used by your MCP client to call this PHP server
2. Webex access token, used by the PHP server to call Webex

This app now supports two ways to get the Webex token:

1. Directly from `WEBEX_ACCESS_TOKEN`
2. Automatically from your token service

Direct token mode:

```bash
WEBEX_EXTENSION_MCP_API_TOKEN=super-secret-token \
WEBEX_ACCESS_TOKEN=your-webex-admin-token \
php -S 127.0.0.1:8083 -t public
```

Token service mode:

```bash
WEBEX_EXTENSION_MCP_API_TOKEN=super-secret-token \
WEBEX_TOKEN_SERVICE_URL='https://your-token-service.example.com/tokenService' \
WEBEX_TOKEN_SERVICE_HEADER='x-token-passphrase' \
WEBEX_TOKEN_SERVICE_PASSPHRASE='your-token-service-passphrase' \
WEBEX_TOKEN_SERVICE_NAME='your-token-name' \
php -S 127.0.0.1:8083 -t public
```

Optional custom MCP header name:

```bash
WEBEX_EXTENSION_MCP_API_TOKEN=super-secret-token \
WEBEX_EXTENSION_MCP_TOKEN_HEADER=X-Widget-Token \
WEBEX_TOKEN_SERVICE_URL='https://your-token-service.example.com/tokenService' \
WEBEX_TOKEN_SERVICE_HEADER='x-token-passphrase' \
WEBEX_TOKEN_SERVICE_PASSPHRASE='your-token-service-passphrase' \
WEBEX_TOKEN_SERVICE_NAME='your-token-name' \
php -S 127.0.0.1:8083 -t public
```

Optional local config file:

```bash
cp config.example.php config.php
```

Then fill in the tokens there.

The included `config.example.php` provides the token service settings. Copy it to `config.php`, set your MCP server token, and configure either a direct Webex access token or your token service URL, passphrase, and token name. The local `config.php` is ignored by Git to keep credentials out of the repository.

Keep deployment URLs, token names, access tokens, and passphrases in environment variables or the ignored local configuration. The example values are placeholders; replace them before deployment. Local configuration variants and backups, `.env` files, logs, and private key files are also ignored. Never force-add files containing credentials.

## Suggested Webex scopes

From the current Webex developer documentation, you will typically need:

- `spark-admin:people_read`

Depending on your tenant configuration and how extension data is exposed, you may also need additional calling-related admin access in Control Hub.

## Example initialize request

```bash
curl -X POST http://127.0.0.1:8083 \
  -H "Content-Type: application/json" \
  -H "X-Webex-Extension-MCP-Token: super-secret-token" \
  -d '{
    "jsonrpc": "2.0",
    "id": 1,
    "method": "initialize"
  }'
```

## Example list request

```bash
curl -X POST http://127.0.0.1:8083 \
  -H "Content-Type: application/json" \
  -H "X-Webex-Extension-MCP-Token: super-secret-token" \
  -d '{
    "jsonrpc": "2.0",
    "id": 2,
    "method": "tools/call",
    "params": {
      "name": "list_webex_calling_extensions",
      "arguments": {
        "max": 50
      }
    }
  }'
```

## Example single-user request

```bash
curl -X POST http://127.0.0.1:8083 \
  -H "Content-Type: application/json" \
  -H "X-Webex-Extension-MCP-Token: super-secret-token" \
  -d '{
    "jsonrpc": "2.0",
    "id": 3,
    "method": "tools/call",
    "params": {
      "name": "get_webex_user_extension",
      "arguments": {
        "email": "user@example.com"
      }
    }
  }'
```

## Next things you may want

- Add caching so large directories are not fetched every call
- Add a dedicated lookup by phone number
- Add support for a more specific Webex Calling endpoint if your tenant exposes extensions outside the People payload
