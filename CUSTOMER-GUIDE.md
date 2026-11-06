# Webex Calling Extension Lookup Service

## Overview

This service provides a simple and secure way to look up **Webex Calling user extensions**.

It is built as an MCP-compatible service in PHP and is intended to sit between a customer-facing application and Webex. Instead of giving the calling system direct access to Webex credentials, this service handles authentication internally and returns only the extension data that is needed.

## What It Does

The service reads user information from Webex and returns extension details for Webex Calling users.

It supports two primary functions:

- **List extensions**
  Returns a list of Webex users that have extension data available.

- **Get one user's extension**
  Returns a single user's extension using one of these lookups:
  - Webex person ID
  - email address
  - display name

## How It Works

The request flow is:

1. A client sends a `POST` request to the service.
2. The request includes an MCP method such as `tools/list` or `tools/call`.
3. The service validates the caller's authentication header.
4. The service retrieves a Webex access token.
   - It can use a token stored directly in configuration
   - Or it can fetch a token from the configured token service
5. The service calls the Webex People API with `callingData=true`.
6. The service looks for extension values in the Webex user record.
7. The extension results are returned to the caller.

## Security Model

This service is designed to keep Webex credentials on the server side.

- The client calling this service uses a separate **MCP access token**
- The Webex access token is never exposed to the client
- The service can retrieve the Webex token from a protected token service using a private passphrase header

This allows customer applications to request extension lookups without storing Webex admin credentials.

## What Data It Returns

When an extension is found, the service can return:

- Webex user ID
- display name
- first name
- last name
- email addresses
- extension
- primary phone number when available
- location ID when available

## Customer Use Cases

Typical use cases include:

- Looking up a user's extension by email address
- Retrieving directory-style extension lists for internal tools
- Powering agent-assist or routing experiences
- Supporting CRM or telephony integrations that need an extension lookup layer

## Available Tools

### `list_webex_calling_extensions`

This tool returns users whose Webex records contain visible extension data.

Optional filters:

- `email`
- `display_name`
- `location_id`
- `org_id`
- `max`

### `get_webex_user_extension`

This tool returns one user's extension.

Recommended lookup order:

1. `person_id`
2. `email`
3. `display_name`

Display name lookups can be ambiguous if more than one user has a similar name.

## Example Service Outcomes

### List extensions

Example result shape:

```json
{
  "count": 2,
  "items": [
    {
      "id": "person-id-1",
      "displayName": "Ada Lovelace",
      "firstName": "Ada",
      "lastName": "Lovelace",
      "emails": ["ada@example.com"],
      "extension": "4101",
      "phoneNumber": "+15551234567",
      "locationId": "location-id-1"
    }
  ]
}
```

### Get one extension

Example result shape:

```json
{
  "id": "person-id-1",
  "displayName": "Ada Lovelace",
  "firstName": "Ada",
  "lastName": "Lovelace",
  "emails": ["ada@example.com"],
  "extension": "4101",
  "phoneNumber": "+15551234567",
  "locationId": "location-id-1"
}
```

## What the Customer Needs to Provide

For the service to work correctly, the customer needs:

- A valid Webex environment with user records that include Calling data
- A Webex token source
  - either a direct Webex access token
  - or a token service endpoint
- An MCP client or application that can call the service over HTTP `POST`
- The service authentication header and token

## Authentication Requirements

The client must send the configured MCP access token header.

Example:

```text
X-Webex-Extension-MCP-Token: your-shared-token
```

The service then handles Webex authentication internally.

## Error Handling

The service returns standard JSON-RPC and HTTP error responses.

Common examples:

- `401 Unauthorized`
  The MCP token header was missing or invalid.

- `400 Parse error`
  The request body was not valid JSON.

- `404 Not found`
  The requested user was found with the supplied lookup criteria, but no matching extension result was available.

- `409 Conflict`
  More than one user matched the lookup, usually when using display name.

- `500` or `502`
  The service could not get a Webex token or complete the Webex API request.

## Important Notes

- This service currently uses the **Webex People API** with `callingData=true`.
- Extension values are read from the user payload returned by Webex.
- If a customer's tenant stores extension details differently, the service may need a small field-mapping update.
- The service is intended as a lookup layer, not as a full user-management or provisioning system.

## Customer Benefits

- No need for the calling application to manage Webex OAuth directly
- Safer handling of Webex credentials
- Simple extension lookup workflow
- Flexible lookup by person ID, email, or display name
- Easy fit for internal tools, CRMs, portals, and telephony integrations

## Summary

This service is a secure Webex Calling extension lookup layer. It allows a client application to request extension information for Webex users while keeping Webex access tokens protected on the server side. It is best suited for customer-facing or internal applications that need reliable extension lookup without direct Webex API integration in the front-end or calling system.
