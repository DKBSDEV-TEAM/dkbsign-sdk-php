# DKBSign PHP SDK

PHP client library for the [DKBSign](https://api.dkbsigns.com) electronic signature API: self-sign PDFs, create multi-signer envelopes, register signature webhooks, verify signed documents, and send email, SMS, and WhatsApp notifications through the gateway.

## Requirements

- PHP 8.1+
- [Composer](https://getcomposer.org/)
- [Guzzle](https://github.com/guzzle/guzzle)

## Installation

```bash
composer require dkbs/dkbsign-sdk-php
```

### Contribution

```bash
git clone git@github.com:DKBSDEV-TEAM/dkbsign-sdk-php.git
cd dkbsign-sdk-php
composer install
```

## Quick start

You need a **base URL** (for example `https://api.dkbsigns.com`) and an **API bearer token** from your DKBSign account.

All API methods return an `HttpResponse` object with:

- `statusCode` — HTTP status (e.g. `200`, `201`, `202`)
- `body` — decoded JSON (`array`)

### Self-signing (two steps)

1. Request an OTP (`sendOtp()`).
2. Submit the PDF, signature image, field placement, and OTP (`selfSign()`).

```php
<?php

use DKBSign\DKBSign;
use DKBSign\Enums\FieldType;
use DKBSign\Enums\SignatureLevel;
use DKBSign\Support\Field;
use DKBSign\Support\Position;

// Step 1: trigger OTP delivery
$otpResponse = new DKBSign('https://api.dkbsigns.com', 'your-api-token')->sendOtp();
// $otpResponse->body['email'], $otpResponse->body['expires_in_minutes']

// Step 2: sign (use the OTP code you received)
$response = (new DKBSign('https://api.dkbsigns.com', 'your-api-token'))
    ->setFile('/path/to/document.pdf')
    ->setSignatureImage('/path/to/signature.png')
    ->setSignatureLevel(SignatureLevel::SIMPLE->value)
    ->addField(page: 0, fields: [
        new Field(FieldType::SIGNATURE->value)
            ->usePosition(new Position(x: 120, y: 200, width: 200, height: 70)),
    ])
    ->selfSign(123456);

// $response->statusCode === 200
// $response->body['document_uuid'], $response->body['signed_pdf_url'], $response->body['verification_url']
```

Use a fresh `DKBSign` instance (or rebuild the fluent chain) before each sign request so page and file state from a previous call is not reused.

### Send an envelope (two steps)

1. Create the batch (`envelopes()`).
2. Queue invitation email(s) (`sendInvitation()`), using each signer's `signing_url` from step 1.

```php
<?php

use DKBSign\DKBSign;
use DKBSign\Enums\FieldType;
use DKBSign\Enums\SignatureLevel;
use DKBSign\Enums\SignatureOrder;
use DKBSign\Support\EmailTemplate;
use DKBSign\Support\Position;
use DKBSign\Support\Signer;

$client = new DKBSign('https://api.dkbsigns.com', 'your-api-token');

// Step 1: create the envelope (does not send email)
$envelope = $client
    ->setDocuments(['/path/to/nda.pdf', '/path/to/annex.pdf'])
    ->setAttachments(0, ['/path/to/id-copy.pdf'])
    ->setEnvelopeTitle('NDA')
    ->setEnvelopeDescription('Please sign this NDA')
    ->setReturnUrl('https://integrator.example/after-sign') // optional
    ->setSignatureOrder(SignatureOrder::ORDERED->value)
    ->setSignatureLevel(SignatureLevel::ADVANCED->value)
    ->setSigners([
        new Signer(
            firstName: 'Jane',
            lastName: 'Doe',
            email: 'jane@example.com',
            phone: '+2250700000001',
            priority: 1,
            positions: [
                new Position(
                    x: 120,
                    y: 200,
                    width: 200,
                    height: 70,
                    page: 0,
                    fieldType: FieldType::SIGNATURE->value,
                    documentIndex: 0,
                ),
                new Position(
                    x: 120,
                    y: 200,
                    width: 200,
                    height: 70,
                    page: 0,
                    fieldType: FieldType::SIGNATURE->value,
                    documentIndex: 1,
                ),
            ],
        ),
    ])
    ->envelopes();

// $envelope->statusCode === 201
// $envelope->body['batch_id'], $envelope->body['signers'][0]['signing_url']
// When setReturnUrl() was used, signing_url includes ?return_url=…

// Step 2: notify signers (202 = queued for delivery)
$signer = $envelope->body['signers'][0];

$queued = $client->sendInvitation(
    recipientEmail: $signer['email'],
    subject: 'Document awaiting signature',
    emailTemplate: new EmailTemplate($signer['signing_url']),
);

// $queued->statusCode === 202
// $queued->body['status'] === 'success'
```

`EmailTemplate` renders a small default HTML body with a sign link. Pass a custom HTML string as the second constructor argument to override it.

For **ordered** signing, run step 2 only for signers at the current priority; the platform invites the next group after each signature. For **`any`**, you can invite everyone right after step 1.

Attachments are stored with a document and are not signed. `setAttachments($documentIndex, $paths)` follows the order of `setDocuments()` (`0` is the first PDF).

## How it works

### Client entry point

`DKBSign` is constructed with the API base URL and token. All HTTP calls send `Authorization: Bearer {token}`.

| Method                                         | HTTP                                      | Purpose                                              |
| ---------------------------------------------- | ----------------------------------------- | ---------------------------------------------------- |
| `sendOtp()`                                    | `POST {baseUrl}/api/v4/sign/otp`          | Start OTP for self-signing                           |
| `selfSign(int $otpCode)`                       | `POST {baseUrl}/api/v4/sign`              | Multipart: PDF, params, signature image              |
| `sendQualifiedOtp(string $email, …)`           | `POST {baseUrl}/api/v4/sign/qualified/otp` | OTP by email, SMS, or WhatsApp                       |
| `qualified(string $otpCode)`                   | `POST {baseUrl}/api/v4/sign/qualified`    | One-shot qualified signature after that OTP          |
| `envelopes()`                                  | `POST {baseUrl}/api/v4/envelopes`         | Multipart: PDF(s), attachments, JSON `payload`       |
| `listSentEnvelopes()`                          | `GET {baseUrl}/api/v4/envelopes`          | Envelopes you created                                |
| `listReceivedEnvelopes()`                      | `GET {baseUrl}/api/v4/envelopes/received` | Envelopes where you are a signer                     |
| `getEnvelope(string $batchId)`                 | `GET {baseUrl}/api/v4/envelopes/{batchId}` | One envelope (status / documents / signers)        |
| `cancelEnvelope(string $batchId, …)`           | `POST …/envelopes/{batchId}/cancel`       | Cancel an in-progress envelope                       |
| `getEnvelopeDocumentFile(string $docUuid)`     | `GET …/envelopes/documents/{docUuid}/file` | Current PDF bytes (signed when available)           |
| `listWebhooks()`                               | `GET {baseUrl}/api/v4/webhooks`           | Registered signature webhooks                        |
| `createWebhook(string $url, …)`                | `POST {baseUrl}/api/v4/webhooks`          | Register HTTPS callback (`secret` once)              |
| `getWebhook` / `updateWebhook` / `deleteWebhook` | `GET` / `PUT` / `DELETE …/webhooks/{uuid}` | Manage a subscription                             |
| `rotateWebhookSecret` / `testWebhook`          | `POST …/rotate-secret` / `…/test`         | Rotate HMAC secret / queue `webhook.test`            |
| `listSignedDocuments(?string $status, …)`      | `GET {baseUrl}/api/v4/documents`          | Your documents (`status`, `page`, `per_page`)        |
| `verifyDocument(string $uuid)`                 | `GET {baseUrl}/api/v4/verify/{uuid}`      | Public check that a document is signed               |
| `sendInvitation(…)`                            | `POST {baseUrl}/api/notifications/email`  | Queue an invitation email                            |
| `sendEmail(…)`                                 | `POST {baseUrl}/api/notifications/email`  | Queue an email, with optional attachments            |
| `sendSms(…)`                                   | `POST {baseUrl}/api/notifications/sms`    | Queue an SMS (`channel` = `sms`)                     |
| `sendWhatsapp(…)`                              | `POST {baseUrl}/api/notifications/sms`    | Queue a WhatsApp message (`channel` = `whatsapp`)    |

### Self-sign configuration

Methods return `$this` so you can chain options before `selfSign()`:

| Method                                 | Description                                  |
| -------------------------------------- | -------------------------------------------- |
| `setFile(string $path)`                | Local path to the PDF to sign                |
| `setSignatureImage(string $path)`      | Local path to the visual signature image     |
| `setSignatureLevel(string $level)`     | Legal/technical level (see `SignatureLevel`) |
| `addField(int $page, Field[] $fields)` | One page of marks; call again for more pages |

Page numbers are **zero-based** (page `0` is the first page). Coordinates are in millimetres from the **bottom-left** of the page (PDF convention), matching the v4 API.

Each `Field` has a `type` (see `FieldType`) and either a `Position` (`x`, `y`, `width`, `height`) or an `Anchor`. A `text` mark also calls `setText()` for the words drawn in the box.

An anchor is text already printed in the PDF, for example `{{signature}}`. The API finds that text and places the mark on it. The printed string must match exactly. `Anchor::$occurrence` (0-based) keeps a single match when the text appears more than once. The page passed to `addField()` limits the search to that page.

```php
use DKBSign\Enums\FieldType;
use DKBSign\Support\Anchor;
use DKBSign\Support\Field;

->addField(page: 0, fields: [
    new Field(FieldType::SIGNATURE->value)
        ->useAnchor(new Anchor(name: '{{signature}}', width: 200, height: 70)),
    new Field(FieldType::TEXT->value)
        ->setText('Lu et approuvé')
        ->usePosition(new Position(x: 20, y: 40, width: 180, height: 40)),
])
```

### Multipart payload (`selfSign`)

1. **`file`** — PDF stream
2. **`params`** — JSON: `pages`, `signature_level`, `otp_code`
3. **`signature_image`** — image stream, sent when `setSignatureImage()` was called. Signature marks use it.

A successful response includes `document_uuid`, `signed_pdf_url`, and `verification_url`.

### Envelope configuration

Chain these before `envelopes()`:

| Method                                      | Description                                      |
| ------------------------------------------- | ------------------------------------------------ |
| `setDocuments(string[] $paths)`             | One or more local PDF paths                      |
| `setAttachments(int $index, string[] $paths)` | Advisory files for that document index         |
| `setEnvelopeTitle(string $title)`           | Title shown to signers                           |
| `setEnvelopeDescription(string $msg)`       | Message to signers                               |
| `setReturnUrl(?string $url)`                | Absolute `http`/`https` URL for post-sign redirect |
| `setSignatureOrder(string $order)`          | `ordered` or `any` (see `SignatureOrder`)        |
| `setSignatureLevel(string $level)`          | Level imposed on all participants                |
| `setSigners(Signer[] $signers)`             | Signers with contact info and field positions    |

Each `Signer` needs `firstName`, `lastName`, `email`, `phone` (E.164, e.g. `+225…`), `priority`, and a list of `Position` marks. An optional `Anchor` is sent as an extra mark: the API looks up `Anchor::$name` in the PDF instead of using `x` and `y`. Group that anchor with `Anchor::$documentIndex` (default `0`).

**Positions per document:** marks are grouped by `Position::$documentIndex` (default `0` = first file in `setDocuments()`). The API expects JSON like `{"0": [{page, x, y, …}], "1": […]}`. An anchor mark in that map is `{"anchor": "{{signature}}", "width": …, "height": …}`. Set `Position::$fieldType` (see `FieldType`) for initials, a QR code, text, a date, an approval, or a seal.

A successful envelope response is HTTP `201` and includes `batch_id`, `title`, `documents` (each with `attachments`), and `signers` (each with `signing_url` and `status`).

**`return_url`:** optional absolute `http`/`https` URL (no embedded credentials). The API stores it on the envelope and appends it as `?return_url=` on every `signing_url`, including automatic invitations for the next signer. After the signer finishes (sign or refuse), the hosted signing page redirects the browser there and adds `status` (`signed` or `refused`) plus `batch_id`.

### Multipart payload (`envelopes`)

1. **`documents[]`** — one part per PDF (with filename)
2. **`attachments_{index}[]`** — optional files for that document index
3. **`payload`** — JSON string: `title`, `message`, `signing_order`, `signature_level`, `signers`, optional `return_url`

### Qualified signature (one shot)

`qualified()` signs one PDF for a person your application has already identified. Call `sendQualifiedOtp()` first. `channel` is `email`, `sms`, or `whatsapp`. For email, pass `subject` and `body` the same way as `sendEmail()`. For SMS or WhatsApp, pass `phoneNumber` and `message` (255 characters). Write `{{otp_code}}` where the code should appear. `email` still identifies the signer: it must match the person on `qualified()`. Then call `setQualifiedSigner()` and pass the code to `qualified()`. The API checks it before issuing a short-lived certificate, signs, then discards the private key. There is no signing link. The level is always `qualified`.

`phone` and `reason` are required, along with the name, email, and identity document. Marks on this endpoint are `signature`, `initials`, or `text`.

```php
use DKBSign\Enums\DocumentType;
use DKBSign\Enums\FieldType;
use DKBSign\Support\Anchor;
use DKBSign\Support\Field;
use DKBSign\Support\IdentityDocument;
use DKBSign\Support\QualifiedSigner;

$client = new DKBSign('https://api.dkbsigns.com', 'your-api-token');
$client->sendQualifiedOtp(
    email: 'awa.kone@example.com',
    channel: 'email',
    subject: 'Votre code de signature',
    body: '<p>Votre code est {{otp_code}}.</p>',
);

$response = $client
    ->setFile('/path/to/document.pdf')
    ->setSignatureImage('/path/to/signature.png') // optional
    ->addField(page: 0, fields: [
        new Field(FieldType::SIGNATURE->value)
            ->useAnchor(new Anchor(name: '{{signature}}', width: 200, height: 70)),
    ])
    ->setQualifiedSigner(new QualifiedSigner(
        firstName: 'Awa',
        lastName: 'Koné',
        email: 'awa.kone@example.com',
        identityDocument: new IdentityDocument(
            type: DocumentType::CNI->value,
            number: 'CI123456789',
        ),
        phone: '+2250700000000',
        reason: 'Acceptation du contrat',
    ))
    ->qualified('123456');
```

Multipart parts:

1. **`file`** — PDF stream
2. **`payload`** — JSON: `otp_code`, `signer` (`first_name`, `last_name`, `email`, `phone`, `reason`, `id_card.document_type`, `id_card.document_number`) and `params.pages`
3. **`signature_image`** — optional PNG or JPEG; only marks of type `signature` use it

`id_card.document_type` is `cni` or `passport` (`DocumentType`). The response masks the identity number to its last four digits and returns `certificate.serial` and `certificate.expires_at`.

### Lists and verification

```php
$documents = $client->listSignedDocuments(status: 'signed');
// $documents->body['documents'], $documents->body['total']

$check = $client->verifyDocument($documents->body['documents'][0]['uuid']);
// $check->body['valid'], $check->body['document']['status']

$sent = $client->listSentEnvelopes();
$received = $client->listReceivedEnvelopes();
$one = $client->getEnvelope($sent->body['envelopes'][0]['batch_id'] ?? '…');
// $sent->body['envelopes'], $received->body['envelopes']
```

`verifyDocument()` asks for JSON (`format=json`). A signed document returns `valid: true`.

### Signature webhooks

Register an HTTPS URL to receive envelope lifecycle and identity verification events (`signer.signed`, `envelope.completed`, `envelope.refused`, `envelope.cancelled`, `identity.pending`, `identity.approved`, `identity.rejected`, `identity.revoked`). The API returns `secret` **once** on create/rotate — store it and verify `X-DKBSign-Signature` on each delivery. Existing webhooks keep their stored event list until you update them.

```php
use DKBSign\DKBSign;
use DKBSign\Enums\WebhookEvent;
use DKBSign\Support\WebhookVerifier;

$client = new DKBSign('https://api.dkbsigns.com', 'your-api-token');

$created = $client->createWebhook(
    'https://partner.example/hooks/dkbsign',
    [
        WebhookEvent::SIGNER_SIGNED,
        WebhookEvent::ENVELOPE_COMPLETED,
        WebhookEvent::ENVELOPE_REFUSED,
        WebhookEvent::ENVELOPE_CANCELLED,
        WebhookEvent::IDENTITY_PENDING,
        WebhookEvent::IDENTITY_APPROVED,
        WebhookEvent::IDENTITY_REJECTED,
        WebhookEvent::IDENTITY_REVOKED,
    ],
);
// $created->statusCode === 201
// $created->body['uuid'], $created->body['secret']  // secret shown once

$uuid = $created->body['uuid'];
$client->testWebhook($uuid);           // 202 — queues webhook.test
$client->listWebhooks();               // { webhooks: […] }
$client->updateWebhook($uuid, ['enabled' => true]);
$client->rotateWebhookSecret($uuid);   // new secret once
$client->deleteWebhook($uuid);

// On your listener (raw request body + header):
$ok = WebhookVerifier::verify(
    $secret,
    $rawBody,
    $_SERVER['HTTP_X_DKBSIGN_SIGNATURE'] ?? '',
);
if ($ok) {
    $event = json_decode($rawBody, true);
    // After envelope.completed, fetch PDF:
    // $pdf = $client->getEnvelopeDocumentFile($event['documents'][0]['uuid']);
    // file_put_contents('signed.pdf', $pdf->body['content']);
}
```

Payloads are JSON metadata only (no PDF bytes). See the docs concept **Signature webhooks** for headers and delivery behaviour.

### Notifications

Send SMS, WhatsApp, and email with the same company-user token. Delivery is asynchronous. See the [notifications guide](https://docs.dkbsigns.com/en/notifications).

`POST /api/notifications/sms` queues a message and returns **202**. WhatsApp uses the same endpoint with `channel` set to `whatsapp`. `phone_number` must be E.164 and start with `+`. `message` is limited to 255 characters.

```php
$client->sendSms('+2250700000001', 'Your code is 00990');
$client->sendWhatsapp('+2250700000001', 'Your code is 00990');
```

`POST /api/notifications/email` also returns **202**. Attachments are optional (max 10): `filename`, `content_base64`, and an optional `mime_type`. The subject is limited to 255 characters. There is no SMS-style quota on email. `sendInvitation()` renders `EmailTemplate` and calls `sendEmail()`.

```php
use DKBSign\Support\EmailAttachment;

$client->sendEmail(
    recipientEmail: 'jane@acme.test',
    subject: 'Document ready',
    body: '<p>Hello</p>',
    attachments: [
        EmailAttachment::fromPath('/path/to/signed.pdf', 'application/pdf'),
    ],
);
```

A queued notification returns:

```json
{ "status": "success", "message": "Notification sent successfuly" }
```

The token is gated by the company modules `email_notifications`, `sms_notifications`, and `whatsapp_notifications`. A license in read-only grace returns **403** `LICENSE_READONLY`. SMS and WhatsApp consume company quota before the job is queued. When the quota is exhausted the response is **429**:

```json
{
  "status": "error",
  "error_code": "SMS_QUOTA_REACHED",
  "message": "Notification quota reached for this company",
  "remaining": 0,
  "limit": 1000
}
```

WhatsApp uses `error_code` `WHATSAPP_QUOTA_REACHED`. The public API does not expose webhook subscriptions for delivery receipts. Treat **202** as accepted for delivery.

### HTTP layer

`DKBSign\Services\HttpClient` wraps Guzzle and returns `HttpResponse`:

- `post()` — multipart requests
- `postJson()` / `putJson()` — JSON POST / PUT
- `get()` — JSON GET
- `getBinary()` — binary GET (PDF downloads)
- `delete()` — DELETE

Failed HTTP status codes surface as Guzzle exceptions unless you handle them around the client.

## Enums

### `SignatureLevel`

| Case        | Value       |
| ----------- | ----------- |
| `SIMPLE`    | `simple`    |
| `ADVANCED`  | `advanced`  |
| `QUALIFIED` | `qualified` |

### `DocumentType`

| Case       | Value      |
| ---------- | ---------- |
| `CNI`      | `cni`      |
| `PASSPORT` | `passport` |

### `SignatureOrder`

| Case      | Value     |
| --------- | --------- |
| `ORDERED` | `ordered` |
| `ANY`     | `any`     |

### `NotificationChannel`

| Case       | Value      |
| ---------- | ---------- |
| `SMS`      | `sms`      |
| `WHATSAPP` | `whatsapp` |
| `EMAIL`    | `email`    |

`sendSms()` and `sendWhatsapp()` set `channel` to `sms` or `whatsapp`. Email is a separate endpoint, so `EMAIL` is not sent on `POST /api/notifications/sms`.

### `FieldType`

| Case        | Value       |
| ----------- | ----------- |
| `SIGNATURE` | `signature` |
| `INITIALS`  | `initials`  |
| `SEAL`      | `seal`      |
| `QRCODE`    | `qrcode`    |
| `DATE`      | `date`      |
| `TEXT`      | `text`      |
| `APPROVAL`  | `approval`  |

Qualified signing accepts `signature`, `initials`, and `text`. Envelopes and self-sign also accept the other types.

### `WebhookEvent`

| Case                  | Value                 |
| --------------------- | --------------------- |
| `SIGNER_SIGNED`       | `signer.signed`       |
| `ENVELOPE_COMPLETED`  | `envelope.completed`  |
| `ENVELOPE_REFUSED`    | `envelope.refused`    |
| `ENVELOPE_CANCELLED`  | `envelope.cancelled`  |
| `IDENTITY_PENDING`    | `identity.pending`    |
| `IDENTITY_APPROVED`   | `identity.approved`   |
| `IDENTITY_REJECTED`   | `identity.rejected`   |
| `IDENTITY_REVOKED`    | `identity.revoked`    |

## Demo

`demo/index.php` is a small page with one tab per feature: self-sign (send OTP, then sign), qualified signature, envelopes, notifications (email, SMS, and WhatsApp), document list and verify, and sent or received envelopes. It loads `.env` then `.env.local` from the project root. The API token stays on the server.

From the repository root, after `composer install` and a filled `.env`:

```bash
php -S localhost:8080 -t demo
```

Open [http://localhost:8080](http://localhost:8080). `DKBSIGN_API_TOKEN` is required. `DKBSIGN_BASE_URL` is optional (default `https://api.dkbsigns.com`). Signer email and phone fields are prefilled from `DKBSIGN_TEST_SIGNER_EMAIL` and `DKBSIGN_TEST_SIGNER_PHONE` when those are set. PDFs and signature images are uploaded in the form.

## Development

Clone the repository and install dependencies:

```bash
composer install
```

Integration tests in `tests/SignatureTest.php` call the live API. Configure credentials in `.env` or `.env.local` (see `.env.example`):

| Variable                       | Required for                     | Description                          |
| ------------------------------ | -------------------------------- | ------------------------------------ |
| `DKBSIGN_API_TOKEN`            | All tests                        | Bearer token                         |
| `DKBSIGN_TEST_EMAIL`           | All tests                        | Account email (OTP test assertion)   |
| `DKBSIGN_TEST_PDF`             | All tests                        | Path to a sample PDF                 |
| `DKBSIGN_TEST_PDF_WITH_ANCHOR` | Anchor tests                     | PDF whose text contains `{{signature}}` |
| `DKBSIGN_TEST_PDF_ATTACHMENT`  | Envelope attachment tests        | Extra file stored with a document    |
| `DKBSIGN_TEST_SIGNATURE_IMAGE` | All tests                        | Path to a signature image            |
| `DKBSIGN_BASE_URL`             | Optional                         | Default `https://api.dkbsigns.com`   |
| `DKBSIGN_TEST_SIGNER_EMAIL`    | Envelope / invitation tests      | External signer inbox                |
| `DKBSIGN_TEST_SIGNER_PHONE`    | Envelope / qualified tests       | E.164 phone                          |

Run tests:

```bash
cp .env.example .env
# Fill in values, then:
./vendor/bin/phpunit -c phpunit.xml.dist tests
```

`tests/bootstrap.php` loads `.env` then `.env.local` into the environment before PHPUnit runs. If required variables are missing, tests are **skipped** (not failed).

## License

[LICENSE](LICENSE).
