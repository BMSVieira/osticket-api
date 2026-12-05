<p align="center">
 <img width="350" src="https://bmsvieira.github.io/osticket-api/images/logo.png">
 <br><br>
 <a href="https://osticket.com/download/"><img src="https://img.shields.io/badge/PHP_minimum-8.2-777BB4?style=for-the-badge&amp;logo=php&amp;logoColor=white" alt="PHP minimum: 8.2"></a>
 <a href="https://github.com/osTicket/osTicket/releases/tag/v1.18.5"><img src="https://img.shields.io/badge/osTicket_tested-v1.18.5-2E7D32?style=for-the-badge" alt="Tested with the latest stable osTicket release: v1.18.5"></a>
 <br><br>
 Welcome to the unofficial OSTicket API!<br><br>
 The purpose of this API is to help the community and leverage the use of OSTicket.<br>
</p>

<p align="center">
Feel free to contribute by open a pull request!
</p><br><br>

## Setup

Serve the `ost_wbs` directory with PHP 8.2 or newer and the `mysqli`
extension (mysqlnd). The native integration was tested with the latest stable
osTicket release (v1.18.5), PHP 8.3 and MariaDB.

| Environment variable | Purpose |
| --- | --- |
| `OSTICKET_ROOT` | Absolute path to the osTicket installation. Enables native operations. |
| `OSTICKET_URL_PATH` | Optional URL path when osTicket is served under a directory, such as `/osticket/`. |
| `OSTICKET_AGENT_KEYS` | JSON mapping of API key IDs to staff IDs. For example, `{"7":12}` binds API key ID 7 to staff ID 12. |

Create a key in **Admin Panel → Manage → API Keys**. In native mode, the
request IP must match the key's registered IP. Native operations use the
bound agent's permissions. Writes and access to internal notes also require
the key's **Can Create Tickets** permission.

Legacy routes can run directly against the database using `OSTICKET_DBHOST`,
`OSTICKET_DBNAME`, `OSTICKET_DBUSER` and `OSTICKET_DBPASS`. Set `TABLE_PREFIX`
in `ost_wbs/config.php` if it differs from `ost_`. Use transactional tables,
such as InnoDB, for writes.

## Requests

In Requester, set the method shown below and use the URL
`http://127.0.0.1/osticket/ost_wbs/index.php`. Add the `apikey` and
`Content-Type: application/json` headers, then paste the example into
**Body → raw JSON**. The `query` field selects the resource and
`condition` selects the operation. Only `query`, `condition` and `sort`
sit outside `parameters` in the custom API body.

To send the same request from Bash, save the JSON as `request.json`:

```bash
export API_URL='http://127.0.0.1/osticket/ost_wbs/index.php'
export OSTICKET_API_KEY='your-api-key'

curl --request GET "$API_URL" \
  --header "apikey: $OSTICKET_API_KEY" \
  --header 'Content-Type: application/json' \
  --data-binary @request.json
```

Clients that omit GET bodies can pass the same values in the URL, for
example `?query=ticket&condition=detail&parameters[ticket_id]=42`.

Custom API responses include `status`, the execution `time` in seconds,
and `data` on success. Check `status` even when HTTP is 200. Errors
include a description in `data` or `message`.
Paginated reads return `items`, `page`, `limit` and `has_more` in `data`.
The maximum page size is 100. Search dates use the database time zone.

## Endpoint reference

[Tickets](#tickets) · [Tasks](#tasks) · [Users](#users) · [Organizations](#organizations) · [Departments](#departments) · [Help topics and FAQ](#help-topics-and-faq) · [SLA plans](#sla-plans) · [Statuses, agents, teams and canned responses](#statuses,-agents,-teams-and-canned-responses)

### Tickets

<details>
<summary><strong>[GET] ticket.search</strong></summary>

Filters use the last update date. `updated_from` is inclusive and `updated_to` is exclusive.

| Field | Type | Required |
| --- | --- | --- |
| `q` | string | No |
| `status_id` | integer | No |
| `dept_id` | integer | No |
| `staff_id` | integer | No |
| `team_id` | integer | No |
| `user_id` | integer | No |
| `updated_from` | date (`YYYY-MM-DD`) | No |
| `updated_to` | date (`YYYY-MM-DD`) | No |
| `overdue` | boolean | No |
| `unanswered` | boolean | No |
| `unassigned` | boolean | No |
| `page` | integer | No |
| `limit` | integer | No |

**Request body**

```json
{
  "query": "ticket",
  "condition": "search",
  "parameters": {
    "unassigned": true,
    "page": 1,
    "limit": 10
  }
}
```

</details>

<details>
<summary><strong>[GET] ticket.detail</strong></summary>

Supply `ticket_id` or `ticket_number`. Returns ticket metadata and visible form values.

| Field | Type | Required |
| --- | --- | --- |
| `ticket_id` | integer | Yes |
| `ticket_number` | string | No |

**Request body**

```json
{
  "query": "ticket",
  "condition": "detail",
  "parameters": {
    "ticket_id": 42
  }
}
```

</details>

<details>
<summary><strong>[GET] ticket.thread</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `ticket_id` | integer | Yes |
| `include_notes` | boolean | No |
| `page` | integer | No |
| `limit` | integer | No |

**Request body**

```json
{
  "query": "ticket",
  "condition": "thread",
  "parameters": {
    "ticket_id": 42,
    "limit": 25
  }
}
```

</details>

<details>
<summary><strong>[GET] ticket.events</strong></summary>

Returns event names, actors and timestamps.

| Field | Type | Required |
| --- | --- | --- |
| `ticket_id` | integer | Yes |
| `page` | integer | No |
| `limit` | integer | No |

**Request body**

```json
{
  "query": "ticket",
  "condition": "events",
  "parameters": {
    "ticket_id": 42
  }
}
```

</details>

<details>
<summary><strong>[GET] ticket.changes</strong></summary>

Pass `data.next_cursor` as `cursor` on the next call. Upsert tickets by ID. The feed omits deletions and updates from the current database second.

| Field | Type | Required |
| --- | --- | --- |
| `cursor` | string | No |
| `limit` | integer | No |

**Request body**

```json
{
  "query": "ticket",
  "condition": "changes",
  "parameters": {
    "limit": 25
  }
}
```

</details>

<details>
<summary><strong>[GET] ticket.attachments</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `ticket_id` | integer | Yes |
| `include_notes` | boolean | No |
| `page` | integer | No |
| `limit` | integer | No |

**Request body**

```json
{
  "query": "ticket",
  "condition": "attachments",
  "parameters": {
    "ticket_id": 42
  }
}
```

</details>

<details>
<summary><strong>[GET] ticket.downloadAttachment</strong></summary>

Decode `data.content_base64` to recover the file. The limit is 8 MiB.

| Field | Type | Required |
| --- | --- | --- |
| `ticket_id` | integer | Yes |
| `attachment_id` | integer | Yes |
| `include_notes` | boolean | No |

**Request body**

```json
{
  "query": "ticket",
  "condition": "downloadAttachment",
  "parameters": {
    "ticket_id": 42,
    "attachment_id": 14
  }
}
```

</details>

<details>
<summary><strong>[GET] ticket.collaborators</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `ticket_id` | integer | Yes |
| `page` | integer | No |
| `limit` | integer | No |

**Request body**

```json
{
  "query": "ticket",
  "condition": "collaborators",
  "parameters": {
    "ticket_id": 42
  }
}
```

</details>

<details>
<summary><strong>[GET] ticket.related</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `ticket_id` | integer | Yes |
| `page` | integer | No |
| `limit` | integer | No |

**Request body**

```json
{
  "query": "ticket",
  "condition": "related",
  "parameters": {
    "ticket_id": 42
  }
}
```

</details>

<details>
<summary><strong>[POST] ticket.reply</strong></summary>

Native replies are recorded without sending customer email. If supplied, `staff_id` must match the key’s agent.

| Field | Type | Required |
| --- | --- | --- |
| `ticket_id` | integer | Yes |
| `body` | string | Yes |
| `staff_id` | integer | No |

**Request body**

```json
{
  "query": "ticket",
  "condition": "reply",
  "parameters": {
    "ticket_id": 42,
    "body": "We are looking into this."
  }
}
```

</details>

<details>
<summary><strong>[POST] ticket.close</strong></summary>

Use a closed status. Native replies are recorded without sending customer email.

| Field | Type | Required |
| --- | --- | --- |
| `ticket_id` | integer | Yes |
| `status_id` | integer | Yes |
| `body` | string | Yes |
| `staff_id` | integer | No |

**Request body**

```json
{
  "query": "ticket",
  "condition": "close",
  "parameters": {
    "ticket_id": 42,
    "status_id": 3,
    "body": "This issue is resolved."
  }
}
```

</details>

<details>
<summary><strong>[POST] ticket.setStatus</strong></summary>

Get configured status IDs from `status.all`.

| Field | Type | Required |
| --- | --- | --- |
| `ticket_id` | integer | Yes |
| `status_id` | integer | Yes |
| `comments` | string | No |

**Request body**

```json
{
  "query": "ticket",
  "condition": "setStatus",
  "parameters": {
    "ticket_id": 42,
    "status_id": 3
  }
}
```

</details>

<details>
<summary><strong>[POST] ticket.assign</strong></summary>

Supply either `staff_id` or `team_id`.

| Field | Type | Required |
| --- | --- | --- |
| `ticket_id` | integer | Yes |
| `staff_id` | integer | No |
| `team_id` | integer | No |
| `comments` | string | No |

**Request body**

```json
{
  "query": "ticket",
  "condition": "assign",
  "parameters": {
    "ticket_id": 42,
    "staff_id": 12
  }
}
```

</details>

<details>
<summary><strong>[POST] ticket.transfer</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `ticket_id` | integer | Yes |
| `dept_id` | integer | Yes |
| `comments` | string | No |

**Request body**

```json
{
  "query": "ticket",
  "condition": "transfer",
  "parameters": {
    "ticket_id": 42,
    "dept_id": 2
  }
}
```

</details>

<details>
<summary><strong>[POST] ticket.addNote</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `ticket_id` | integer | Yes |
| `body` | string | Yes |
| `title` | string | No |

**Request body**

```json
{
  "query": "ticket",
  "condition": "addNote",
  "parameters": {
    "ticket_id": 42,
    "title": "Follow-up",
    "body": "Checked the delivery record."
  }
}
```

</details>

<details>
<summary><strong>[POST] ticket.updateFields</strong></summary>

The field must belong to a form already attached to the ticket.

| Field | Type | Required |
| --- | --- | --- |
| `ticket_id` | integer | Yes |
| `field_id` | integer | Yes |
| `value` | string, number or boolean | Yes |
| `comments` | string | No |

**Request body**

```json
{
  "query": "ticket",
  "condition": "updateFields",
  "parameters": {
    "ticket_id": 42,
    "field_id": 20,
    "value": "Updated subject"
  }
}
```

</details>

<details>
<summary><strong>[POST] ticket.addCollaborator</strong></summary>

Repeating the request returns the existing collaborator.

| Field | Type | Required |
| --- | --- | --- |
| `ticket_id` | integer | Yes |
| `user_id` | integer | Yes |

**Request body**

```json
{
  "query": "ticket",
  "condition": "addCollaborator",
  "parameters": {
    "ticket_id": 42,
    "user_id": 17
  }
}
```

</details>

<details>
<summary><strong>[POST] ticket.link</strong></summary>

Creates a visual link. `ticket_id` is the parent and `related_ticket_id` is the child.

| Field | Type | Required |
| --- | --- | --- |
| `ticket_id` | integer | Yes |
| `related_ticket_id` | integer | Yes |

**Request body**

```json
{
  "query": "ticket",
  "condition": "link",
  "parameters": {
    "ticket_id": 42,
    "related_ticket_id": 43
  }
}
```

</details>

<details>
<summary><strong>[POST] ticket.unlink</strong></summary>

Removes the selected visual link.

| Field | Type | Required |
| --- | --- | --- |
| `ticket_id` | integer | Yes |
| `related_ticket_id` | integer | Yes |

**Request body**

```json
{
  "query": "ticket",
  "condition": "unlink",
  "parameters": {
    "ticket_id": 42,
    "related_ticket_id": 43
  }
}
```

</details>

<details>
<summary><strong>[GET] ticket.specific</strong></summary>

Legacy lookup. `id` can be a ticket ID or number.

| Field | Type | Required |
| --- | --- | --- |
| `id` | integer or string | Yes |

**Request body**

```json
{
  "query": "ticket",
  "condition": "specific",
  "parameters": {
    "id": 42
  }
}
```

</details>

<details>
<summary><strong>[GET] ticket.all · status</strong></summary>

Legacy listing. `status` requires `status`, `creationDate` and `lastUpdateDate` require both dates, and `statusByDate` requires all three.

| Field | Type | Required |
| --- | --- | --- |
| `sort` | string | Yes |
| `status` | integer | Depends on sort |
| `start_date` | date (`YYYY-MM-DD`) | Depends on sort |
| `end_date` | date (`YYYY-MM-DD`) | Depends on sort |

**Request body**

```json
{
  "query": "ticket",
  "condition": "all",
  "sort": "status",
  "parameters": {
    "status": 1
  }
}
```

</details>

<details>
<summary><strong>[POST] ticket.add</strong></summary>

Legacy creation may omit form entries. For custom fields, use the official endpoint below.

| Field | Type | Required |
| --- | --- | --- |
| `title` | string | Yes |
| `subject` | string | Yes |
| `user_id` | integer | Yes |
| `priority_id` | integer | Yes |
| `status_id` | integer | Yes |
| `dept_id` | integer | Yes |
| `sla_id` | integer | Yes |
| `topic_id` | integer | Yes |

**Request body**

```json
{
  "query": "ticket",
  "condition": "add",
  "parameters": {
    "title": "Order issue",
    "subject": "Missing item",
    "user_id": 17,
    "priority_id": 2,
    "status_id": 1,
    "dept_id": 1,
    "sla_id": 1,
    "topic_id": 10
  }
}
```

</details>

### Tasks

<details>
<summary><strong>[GET] tasks.all · byTicket</strong></summary>

Use `byTicket` or `creationDate`. The latter also requires both dates.

| Field | Type | Required |
| --- | --- | --- |
| `sort` | string | Yes |
| `ticket_id` | integer | Yes |
| `start_date` | date (`YYYY-MM-DD`) | No |
| `end_date` | date (`YYYY-MM-DD`) | No |

**Request body**

```json
{
  "query": "tasks",
  "condition": "all",
  "sort": "byTicket",
  "parameters": {
    "ticket_id": 42
  }
}
```

</details>

<details>
<summary><strong>[GET] tasks.specific</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `id` | integer | Yes |

**Request body**

```json
{
  "query": "tasks",
  "condition": "specific",
  "parameters": {
    "id": 7
  }
}
```

</details>

<details>
<summary><strong>[POST] tasks.add</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `ticket_id` | integer | Yes |
| `title` | string | Yes |
| `body` | string | Yes |

**Request body**

```json
{
  "query": "tasks",
  "condition": "add",
  "parameters": {
    "ticket_id": 42,
    "title": "Verify the order",
    "body": "Check the warehouse record."
  }
}
```

</details>

<details>
<summary><strong>[POST] tasks.setStatus</strong></summary>

Use `open` or `closed`.

| Field | Type | Required |
| --- | --- | --- |
| `task_id` | integer | Yes |
| `status` | string | Yes |
| `comments` | string | No |

**Request body**

```json
{
  "query": "tasks",
  "condition": "setStatus",
  "parameters": {
    "task_id": 7,
    "status": "closed"
  }
}
```

</details>

### Users

<details>
<summary><strong>[POST] user.add</strong></summary>

Supply an osTicket-compatible password hash, such as bcrypt. Set `default_email_id` to `0` to use the new email as the primary address.

| Field | Type | Required |
| --- | --- | --- |
| `name` | string | Yes |
| `email` | string | Yes |
| `password` | string | Yes |
| `timezone` | string | Yes |
| `phone` | string | Yes |
| `org_id` | integer | Yes |
| `default_email_id` | integer | Yes |
| `status` | integer | Yes |

**Request body**

```json
{
  "query": "user",
  "condition": "add",
  "parameters": {
    "name": "Example Customer",
    "email": "customer@example.com",
    "password": "YOUR_COMPATIBLE_PASSWORD_HASH",
    "timezone": "Europe/Lisbon",
    "phone": "+351 210 000 000",
    "org_id": 0,
    "default_email_id": 0,
    "status": 0
  }
}
```

**Example response · HTTP 200 OK**

```json
{
  "status": "Success",
  "time": 0.012,
  "data": 17
}
```

`data` is the new user ID.

</details>

<details>
<summary><strong>[GET] user.specific · id</strong></summary>

Use `sort: "email"` with `parameters.email` to look up by email.

| Field | Type | Required |
| --- | --- | --- |
| `sort` | string | Yes |
| `id` | integer | Yes |

**Request body**

```json
{
  "query": "user",
  "condition": "specific",
  "sort": "id",
  "parameters": {
    "id": 17
  }
}
```

</details>

<details>
<summary><strong>[GET] user.specific · email</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `sort` | string | Yes |
| `email` | string | Yes |

**Request body**

```json
{
  "query": "user",
  "condition": "specific",
  "sort": "email",
  "parameters": {
    "email": "customer@example.com"
  }
}
```

</details>

<details>
<summary><strong>[GET] user.all · creationDate</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `sort` | string | Yes |
| `start_date` | date (`YYYY-MM-DD`) | Yes |
| `end_date` | date (`YYYY-MM-DD`) | Yes |

**Request body**

```json
{
  "query": "user",
  "condition": "all",
  "sort": "creationDate",
  "parameters": {
    "start_date": "2026-01-01",
    "end_date": "2027-01-01"
  }
}
```

</details>

### Organizations

<details>
<summary><strong>[GET] organization.all</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `q` | string | No |
| `page` | integer | No |
| `limit` | integer | No |

**Request body**

```json
{
  "query": "organization",
  "condition": "all",
  "parameters": {
    "q": "Example"
  }
}
```

</details>

<details>
<summary><strong>[GET] organization.specific</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `org_id` | integer | Yes |

**Request body**

```json
{
  "query": "organization",
  "condition": "specific",
  "parameters": {
    "org_id": 1
  }
}
```

</details>

<details>
<summary><strong>[GET] organization.users</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `org_id` | integer | Yes |
| `page` | integer | No |
| `limit` | integer | No |

**Request body**

```json
{
  "query": "organization",
  "condition": "users",
  "parameters": {
    "org_id": 1
  }
}
```

</details>

### Departments

<details>
<summary><strong>[POST] department.add</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `name` | string | Yes |
| `signature` | string | Yes |
| `flags` | integer | Yes |

**Request body**

```json
{
  "query": "department",
  "condition": "add",
  "parameters": {
    "name": "Support Operations",
    "signature": "Support team",
    "flags": 1
  }
}
```

</details>

<details>
<summary><strong>[GET] department.specific</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `id` | integer | Yes |

**Request body**

```json
{
  "query": "department",
  "condition": "specific",
  "parameters": {
    "id": 1
  }
}
```

</details>

<details>
<summary><strong>[GET] department.all · name</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `sort` | string | Yes |

**Request body**

```json
{
  "query": "department",
  "condition": "all",
  "sort": "name"
}
```

</details>

<details>
<summary><strong>[GET] department.all · creationDate</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `sort` | string | Yes |
| `start_date` | date (`YYYY-MM-DD`) | Yes |
| `end_date` | date (`YYYY-MM-DD`) | Yes |

**Request body**

```json
{
  "query": "department",
  "condition": "all",
  "sort": "creationDate",
  "parameters": {
    "start_date": "2026-01-01",
    "end_date": "2027-01-01"
  }
}
```

</details>

### Help topics and FAQ

<details>
<summary><strong>[GET] topics.all</strong></summary>

**Request body**

```json
{
  "query": "topics",
  "condition": "all"
}
```

</details>

<details>
<summary><strong>[GET] topics.specific · id</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `sort` | string | Yes |
| `id` | integer | Yes |

**Request body**

```json
{
  "query": "topics",
  "condition": "specific",
  "sort": "id",
  "parameters": {
    "id": 10
  }
}
```

</details>

<details>
<summary><strong>[GET] topics.specific · name</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `sort` | string | Yes |
| `name` | string | Yes |

**Request body**

```json
{
  "query": "topics",
  "condition": "specific",
  "sort": "name",
  "parameters": {
    "name": "General Inquiry"
  }
}
```

</details>

<details>
<summary><strong>[GET] topics.fields</strong></summary>

Returns internal field names, types and required flags.

| Field | Type | Required |
| --- | --- | --- |
| `topic_id` | integer | Yes |

**Request body**

```json
{
  "query": "topics",
  "condition": "fields",
  "parameters": {
    "topic_id": 10
  }
}
```

</details>

<details>
<summary><strong>[GET] faq.all</strong></summary>

**Request body**

```json
{
  "query": "faq",
  "condition": "all"
}
```

</details>

<details>
<summary><strong>[GET] faq.specific</strong></summary>

`id` is the FAQ category ID.

| Field | Type | Required |
| --- | --- | --- |
| `id` | integer | Yes |

**Request body**

```json
{
  "query": "faq",
  "condition": "specific",
  "parameters": {
    "id": 1
  }
}
```

</details>

### SLA plans

<details>
<summary><strong>[GET] sla.all · creationDate</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `sort` | string | Yes |
| `start_date` | date (`YYYY-MM-DD`) | Yes |
| `end_date` | date (`YYYY-MM-DD`) | Yes |

**Request body**

```json
{
  "query": "sla",
  "condition": "all",
  "sort": "creationDate",
  "parameters": {
    "start_date": "2026-01-01",
    "end_date": "2027-01-01"
  }
}
```

</details>

<details>
<summary><strong>[GET] sla.specific</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `id` | integer | Yes |

**Request body**

```json
{
  "query": "sla",
  "condition": "specific",
  "parameters": {
    "id": 1
  }
}
```

</details>

<details>
<summary><strong>[POST] sla.add</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `name` | string | Yes |
| `flags` | integer | Yes |
| `grace_period` | integer | Yes |
| `schedule_id` | integer | Yes |
| `notes` | string | Yes |

**Request body**

```json
{
  "query": "sla",
  "condition": "add",
  "parameters": {
    "name": "Next business day",
    "flags": 1,
    "grace_period": 24,
    "schedule_id": 1,
    "notes": "Example plan"
  }
}
```

</details>

<details>
<summary><strong>[DELETE] sla.delete</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `id` | integer | Yes |

**Request body**

```json
{
  "query": "sla",
  "condition": "delete",
  "parameters": {
    "id": 9
  }
}
```

</details>

### Statuses, agents, teams and canned responses

<details>
<summary><strong>[GET] status.all</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `state` | string | No |
| `page` | integer | No |
| `limit` | integer | No |

**Request body**

```json
{
  "query": "status",
  "condition": "all",
  "parameters": {
    "state": "open"
  }
}
```

</details>

<details>
<summary><strong>[GET] staff.all</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `page` | integer | No |
| `limit` | integer | No |

**Request body**

```json
{
  "query": "staff",
  "condition": "all",
  "parameters": {
    "page": 1,
    "limit": 25
  }
}
```

</details>

<details>
<summary><strong>[GET] team.all</strong></summary>

| Field | Type | Required |
| --- | --- | --- |
| `page` | integer | No |
| `limit` | integer | No |

**Request body**

```json
{
  "query": "team",
  "condition": "all",
  "parameters": {
    "page": 1,
    "limit": 25
  }
}
```

</details>

<details>
<summary><strong>[GET] cannedResponse.all</strong></summary>

Template variables are returned as stored.

| Field | Type | Required |
| --- | --- | --- |
| `dept_id` | integer | No |
| `page` | integer | No |
| `limit` | integer | No |

**Request body**

```json
{
  "query": "cannedResponse",
  "condition": "all",
  "parameters": {
    "dept_id": 1
  }
}
```

</details>

### Official ticket creation with custom fields

Use `[POST] /api/tickets.json` with `X-API-Key` and
`Content-Type: application/json`. Use `topics.fields` to discover the
internal `name` of each field attached to the selected help topic. For
example, `order_number` below represents a field configured for topic 10.

**Request body**

```json
{
  "name": "Example Customer",
  "email": "customer@example.com",
  "subject": "Order issue",
  "message": "An item is missing.",
  "topicId": 10,
  "order_number": "ORD-12345"
}
```

**Example response · HTTP 201 Created**

```text
123456
```

The response body is the ticket number. The official endpoint also applies
osTicket's form validation and routing rules.
