<script setup lang="ts">
import { withBase } from 'vitepress';
import {
    PhArrowFatLinesUp,
    PhShieldCheck,
    PhSparkle,
    PhClockCountdown,
    PhTelevisionSimple,
    PhSpeakerHifi,
    PhPuzzlePiece,
    PhHardDrives,
} from '@phosphor-icons/vue';

const features = [
    {
        icon: PhArrowFatLinesUp,
        title: 'Crowd voting',
        text: 'Guests request tracks and vote them up or down. The highest Score plays next. Voting stops once a Request is sent to the Player, and so do the appeals.',
        link: '/docs/using-it',
    },
    {
        icon: PhShieldCheck,
        title: 'Moderation',
        text: 'Owners and Moderators remove and schedule Requests, set Rules, and approve or reject Flagged Requests. For when democracy goes wrong.',
        link: '/docs/running-a-party',
    },
    {
        icon: PhSparkle,
        title: 'AI Request Review',
        text: 'An optional mod screens Requests against your Rules before they reach the Queue, so a robot can say no for you.',
        link: '/mods/ai-request-review',
    },
    {
        icon: PhClockCountdown,
        title: 'Scheduled Requests',
        text: 'Queue a track to play at a set time, like the opening set or last orders. Some things are too important to put to a vote.',
        link: '/docs/running-a-party',
    },
    {
        icon: PhTelevisionSimple,
        title: 'TV page',
        text: 'Puts the party code, a QR code to join and what is playing on the big screen, along with who requested it.',
        link: '/docs/running-a-party',
    },
    {
        icon: PhSpeakerHifi,
        title: 'Players',
        text: 'The Web Player plays in a browser tab. Encore turns a Raspberry Pi into a Spotify Connect speaker.',
        link: '/docs/configure',
    },
    {
        icon: PhPuzzlePiece,
        title: 'Mods',
        text: 'Trust, Whamageddon and AI Request Review ship in the box. Whamageddon is exactly what it sounds like. Write your own for anything else.',
        link: '/mods/',
    },
    {
        icon: PhHardDrives,
        title: 'Self-hosted and LAN-ready',
        text: 'One Docker Compose file. Websockets share the app hostname, so there is nothing else to expose. Your server, your data, your fault.',
        link: '/docs/install',
    },
];
</script>

<template>
    <section class="home-features" aria-labelledby="features-title">
        <h2 id="features-title">What you get</h2>
        <ul>
            <li v-for="f in features" :key="f.title">
                <a :href="withBase(f.link)">
                    <span class="icon"><component :is="f.icon" :size="19" weight="fill" /></span>
                    <span class="body">
                        <span class="title">{{ f.title }}</span>
                        <span class="text">{{ f.text }}</span>
                    </span>
                </a>
            </li>
        </ul>
    </section>
</template>

<style scoped>
.home-features { padding: 24px 0 40px; }
.home-features h2 {
    font-family: var(--disp);
    font-size: 24px;
    font-weight: 700;
    letter-spacing: -0.015em;
    margin: 0 0 20px;
    color: var(--txt);
}
.home-features ul {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    column-gap: 48px;
}
.home-features li { margin: 0; border-bottom: 1px solid var(--line); }
.home-features a {
    display: flex;
    gap: 16px;
    padding: 22px 0;
    text-decoration: none;
    color: inherit;
}
.home-features .icon {
    flex: none;
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    border-radius: 10px;
    background: var(--ind-s);
    color: var(--link);
}
.home-features .body { display: grid; gap: 4px; }
.home-features .title {
    font-family: var(--disp);
    font-size: 16px;
    font-weight: 700;
    letter-spacing: -0.01em;
    color: var(--txt);
    transition: color 0.18s;
}
.home-features a:hover .title { color: var(--link); }
.home-features .text { font-size: 14px; line-height: 1.6; color: var(--dim); max-width: 46ch; }

@media (max-width: 760px) {
    .home-features ul { grid-template-columns: 1fr; }
}
</style>
