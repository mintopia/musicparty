---
layout: home
title: Music Party
titleTemplate: The playlist the whole room controls
---

<HomeHero />

<HomeSteps />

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
  <p><strong>Want a dedicated speaker?</strong> <a href="https://pimusic.stream">Encore</a> turns a Raspberry Pi into a
  Spotify Connect speaker that plays your Party's queue.</p>
</div>
