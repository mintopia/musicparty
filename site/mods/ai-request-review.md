# AI Request Review

Asks an AI model to review each new Request before it joins the queue. The model can:

- **allow** the request,
- **flag** it so Owners and Moderators see it for review,
- **reject** it with a reason shown to the requester.

If the model is unreachable, slow, or returns something unusable, the request is allowed. A broken endpoint never blocks the queue.

## Enable it

Turn the mod on in **Admin > Mods**, then in the Party's **Mods** tab. It needs an API key; until one is saved the tab shows *Needs an API key*.

## Drivers

| Driver | Use it for |
| --- | --- |
| TypeSafe (default) | A decision model that scores each request, through OpenRouter or direct TypeSafe. |
| OpenAI-compatible | Any chat model behind an OpenAI-style API, including self-hosted ones. |

## Settings

| Setting | Code | Default | Notes |
| --- | --- | --- | --- |
| Driver | `driver` | TypeSafe | Which engine reviews requests. |
| Endpoint | `endpoint` | none | OpenAI-compatible only. Base URL of the API. Must be a public address unless internal endpoints are allowed. |
| API Key | `api_key` | none | Used by both engines. Stored encrypted and never shown again. |
| Model | `model` | none | OpenAI-compatible only. The chat model to ask. |
| TypeSafe endpoint | `decision_endpoint` | OpenRouter | TypeSafe only. An http or https URL. Direct TypeSafe is `https://api.typesafe.ai/v1/systemone`. Checked when saved. |
| TypeSafe model | `decision_model` | built-in default | TypeSafe only. Use `jev-latest` for direct TypeSafe. |
| Confidence threshold (%) | `confidence_percentage` | built-in default | TypeSafe only, 0 to 100. At or above this confidence the rating is acted on; below it the request is allowed. |
| Include party context | `include_party_context` | on | Sends a short music-only summary of the Party: recent, best-rated and most downvoted tracks, the most upvoted and downvoted requests, top artists and a few stats. No names or user data. |
| Timeout (seconds) | `timeout` | 10 | 1 to 20. Capped at 20 seconds. |
| Guidelines | `guidelines` | sensible default | What this Party does and does not want. The settings page previews the full prompt the model receives. |
| Allow internal endpoints | `allow_internal_endpoints` | off | Site admins only. Allows private, loopback or link-local endpoints, for self-hosted models. |

## Self-hosted models

Endpoints on a LAN IP or a Docker service name are refused when saving. A site admin must first turn on **Allow internal endpoints** in **Admin > Mods**, then the Owner can save the endpoint.

## Logs

Set `LOG_AI_REVIEW_LEVEL` in the environment to control review logging; `debug` records the prompts and responses.
