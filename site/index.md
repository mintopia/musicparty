---
layout: home
title: Music Party
titleTemplate: The playlist the whole room controls
---

<HomeHero />

<HomeSteps />

<div class="home-guest">

## What guests see

The Queue, live in any browser: what is playing now, every Request with who asked for it, and the votes that decide
what plays next.

<img class="shot shot-light" src="/screenshots/light-desktop-queue.png" width="1440" height="900" alt="The Queue in a browser: the track playing now, then each Request with its requester, length and up and down votes" />
<img class="shot shot-dark" src="/screenshots/dark-desktop-queue.png" width="1440" height="900" alt="The Queue in a browser: the track playing now, then each Request with its requester, length and up and down votes" />

</div>

<div class="home-install">

## The whole install

The app, websockets, queue workers, scheduler and database, in one Compose file. Copy it and
`example/.env.example` from the [repository](https://github.com/mintopia/musicparty/tree/develop/example), rename the
second to `.env` and fill it in.

<<< @/../example/docker-compose.yml{yaml}

```bash
docker compose up -d
```

Then point your reverse proxy at `127.0.0.1:8080` and log in. [Full walkthrough](/getting-started/)

</div>

<HomeFeatures />

<div class="home-encore">
  <img src="/brand/encore-mark.svg" alt="" width="44" height="44" />
  <p>For a dedicated speaker, <a href="https://pimusic.stream">Encore</a> turns a Raspberry Pi into a
  Spotify Connect speaker that plays your Party's Queue.</p>
</div>
