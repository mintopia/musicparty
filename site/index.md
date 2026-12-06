---
layout: home
hero:
  name: Music Party
  text: The playlist the whole room controls
  tagline: Guests request tracks and vote. The top request plays next.
  actions:
    - theme: brand
      text: Get started
      link: /getting-started/
    - theme: alt
      text: View on GitHub
      link: https://github.com/mintopia/musicparty
---

<section class="home-section">

## How it works

1. **Start a Party.** Log in and create a Party. You are its Owner, and you get a short code.
2. **Put the code on the TV.** Open the TV page on the big screen. It shows the code and a QR code to join.
3. **The room requests and votes.** Guests sign in on their phones, request tracks and vote. The top request plays next.

</section>

<section class="home-section">

## Features

<div class="home-grid">
  <div><h3>Crowd voting</h3><p>Guests request tracks and vote them up or down. The top request plays next.</p></div>
  <div><h3>Moderation</h3><p>Roles, Flagged Requests and Rules keep the queue in check.</p></div>
  <div><h3>AI Request Review</h3><p>An optional mod screens requests against your Rules before they reach the queue.</p></div>
  <div><h3>Scheduled Requests</h3><p>Queue tracks to land at a set time, like the opening set or last orders.</p></div>
  <div><h3>TV page</h3><p>Show the party code, a QR code to join and what is playing on the big screen.</p></div>
  <div><h3>Players</h3><p>The Web Player plays in a browser. Encore turns a Pi into a Spotify Connect speaker.</p></div>
  <div><h3>Mods</h3><p>Extend the party with bundled mods or write your own.</p></div>
  <div><h3>Self-hosted and LAN-ready</h3><p>One Docker Compose file. Websockets share the hostname, so nothing else to expose.</p></div>
</div>

</section>

<section class="home-section">

## Tour

<div class="home-tour">
  <figure>
    <img class="shot shot-light" src="/screenshots/light-phone-queue.png" alt="The Queue: vote requests up or down, light mode" />
    <img class="shot shot-dark" src="/screenshots/dark-phone-queue.png" alt="The Queue: vote requests up or down, dark mode" />
    <figcaption>The Queue: vote requests up or down</figcaption>
  </figure>
  <figure>
    <img class="shot shot-light" src="/screenshots/light-phone-search.png" alt="Search and request a track, light mode" />
    <img class="shot shot-dark" src="/screenshots/dark-phone-search.png" alt="Search and request a track, dark mode" />
    <figcaption>Search and request a track</figcaption>
  </figure>
  <figure>
    <img class="shot shot-light" src="/screenshots/light-desktop-tv.png" alt="The TV page with the party code and QR, light mode" />
    <img class="shot shot-dark" src="/screenshots/dark-desktop-tv.png" alt="The TV page with the party code and QR, dark mode" />
    <figcaption>The TV page with the party code and QR</figcaption>
  </figure>
  <figure>
    <img class="shot shot-light" src="/screenshots/light-desktop-moderation.png" alt="Moderation: roles and Rules, light mode" />
    <img class="shot shot-dark" src="/screenshots/dark-desktop-moderation.png" alt="Moderation: roles and Rules, dark mode" />
    <figcaption>Moderation: roles and Rules</figcaption>
  </figure>
  <figure>
    <img class="shot shot-light" src="/screenshots/light-desktop-flagged.png" alt="Flagged Requests awaiting review, light mode" />
    <img class="shot shot-dark" src="/screenshots/dark-desktop-flagged.png" alt="Flagged Requests awaiting review, dark mode" />
    <figcaption>Flagged Requests awaiting review</figcaption>
  </figure>
  <figure>
    <img class="shot shot-light" src="/screenshots/light-desktop-admin.png" alt="The admin dashboard, light mode" />
    <img class="shot shot-dark" src="/screenshots/dark-desktop-admin.png" alt="The admin dashboard, dark mode" />
    <figcaption>The admin dashboard</figcaption>
  </figure>
</div>

</section>

<section class="home-section">

## Run it yourself

The whole install is one Compose file: the app, websockets, queue workers, scheduler and database. See the
[quick start](/getting-started/) for the `.env` and reverse proxy steps.

<<< @/../example/docker-compose.yml{yaml}

</section>

<section class="home-section">

<div class="home-callout">

**Want a dedicated speaker?** [Encore](https://pimusic.stream) is a self-hosted Spotify Connect speaker that plays
your Party's queue on a Raspberry Pi.

</div>

</section>
