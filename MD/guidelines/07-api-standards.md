# API Standards

## Standard JSON Response Structure

For application JSON APIs, preserve the established response contract. Use the shape below for new endpoints unless an integration specifies another contract. Do not wrap Livewire responses, HTML redirects, streams, or bodyless 204 responses in this envelope.

```json
{
  "success": true,
  "message": "User created successfully.",
  "data": { ... },
  "errors": null
}
```

```json
{
  "success": false,
  "message": "Validation failed.",
  "data": null,
  "errors": {
    "email": ["The email field is required."],
    "name": ["The name field must not exceed 255 characters."]
  }
}
```

---

## HTTP Status Codes

| Code | Meaning | When to use |
|---|---|---|
| 200 | OK | Successful GET, PUT, PATCH |
| 201 | Created | Successful POST (resource created) |
| 204 | No Content | Successful DELETE (nothing to return) |
| 400 | Bad Request | Malformed request, missing params |
| 401 | Unauthorized | Not logged in |
| 403 | Forbidden | Logged in but no permission |
| 404 | Not Found | Resource does not exist |
| 422 | Unprocessable Entity | Validation errors |
| 429 | Too Many Requests | Rate limit exceeded |
| 500 | Server Error | Unexpected server-side failure |

---

## HTTP Methods

| Method | Purpose | Example |
|---|---|---|
| GET | Read / fetch | `GET /api/users` |
| POST | Create | `POST /api/users` |
| PUT | Full update | `PUT /api/users/1` |
| PATCH | Partial update | `PATCH /api/users/1` |
| DELETE | Delete | `DELETE /api/users/1` |

---

## Route Naming (REST)

| Action | Method | Route | Route Name |
|---|---|---|---|
| List all | GET | `/api/users` | `users.index` |
| Show one | GET | `/api/users/{id}` | `users.show` |
| Create | POST | `/api/users` | `users.store` |
| Update | PUT/PATCH | `/api/users/{id}` | `users.update` |
| Delete | DELETE | `/api/users/{id}` | `users.destroy` |

---

## Request Validation Rules (Laravel)

Prefer Form Requests for substantial or reused HTTP validation. Simple controller validation is acceptable; Livewire uses component validation. Share domain rules without forcing HTTP requests into components or services.

```
required         — field must be present and not empty
nullable         — field can be null
string           — must be a string
integer          — must be an integer
numeric          — must be a number
boolean          — must be true/false
email            — must be valid email format
max:255          — max character length
min:1            — min value or length
in:active,inactive — must be one of listed values
exists:table,col — must exist in DB
unique:table,col — must be unique in DB
mimes:jpg,png    — allowed file types
max:2048         — max file size in KB
```

---

## Rules

- Always validate on the server — never trust client input
- Follow the response contract and exceptions defined above
- Never expose raw DB errors to the client
- Never expose IDs in public-facing responses if not needed
- Use pagination for list endpoints — never return all records unbounded
- Use queues for emails and heavy operations — never block the response
- Rate limit sensitive endpoints (login, OTP, password reset)
- For endpoints accepting image/file uploads: enforce the max size limit server-side, create the destination folder if it doesn't already exist, then store the upload and rename it based on the upload context (e.g. {context}_{uuid}.{ext}) rather than the original filename (see 06-security-guide.md for upload safety and 04-naming-conventions.md for the rename pattern).
