<script setup lang="ts">
import { withBase } from 'vitepress';

const steps = [
    {
        title: 'Start a Party',
        text: 'Log in and create a Party. You get a short code, and as its Owner, the blame.',
        link: '/docs/running-a-party',
    },
    {
        title: 'Put the code on the TV',
        text: 'Open the TV page on the big screen. It shows the code and a QR code, so nobody can say they missed it.',
        link: '/docs/running-a-party',
    },
    {
        title: 'The room requests and votes',
        text: 'Guests sign in from their computers or phones, request tracks and vote. The top Request plays next, like it or not.',
        link: '/docs/using-it',
    },
];
</script>

<template>
    <section class="home-steps" aria-labelledby="steps-title">
        <h2 id="steps-title">Three steps to a playlist nobody fully agrees on</h2>
        <ol>
            <li v-for="s in steps" :key="s.title">
                <a :href="withBase(s.link)">
                    <span class="title">{{ s.title }}</span>
                    <span class="text">{{ s.text }}</span>
                </a>
            </li>
        </ol>
    </section>
</template>

<style scoped>
.home-steps { padding: 16px 0 8px; }
.home-steps h2 {
    font-family: var(--disp);
    font-size: 24px;
    font-weight: 700;
    letter-spacing: -0.015em;
    margin: 0 0 20px;
    color: var(--txt);
}
.home-steps ol {
    counter-reset: step;
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
}
.home-steps li { counter-increment: step; margin: 0; }
.home-steps li + li { border-left: 1px solid var(--line); }
.home-steps a {
    display: grid;
    grid-template-columns: 32px 1fr;
    column-gap: 14px;
    row-gap: 4px;
    align-content: start;
    height: 100%;
    padding: 6px 22px 6px 0;
    text-decoration: none;
    color: inherit;
}
.home-steps li + li a { padding-left: 22px; }
.home-steps a::before {
    content: counter(step);
    grid-row: span 2;
    width: 32px;
    height: 32px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: var(--ind-s);
    color: var(--link);
    font: 700 14px/1 var(--disp);
    font-variant-numeric: tabular-nums;
}
.home-steps .title {
    font-family: var(--disp);
    font-size: 16px;
    font-weight: 700;
    letter-spacing: -0.01em;
    color: var(--txt);
    transition: color 0.18s;
}
.home-steps a:hover .title { color: var(--link); }
.home-steps .text { font-size: 14px; line-height: 1.55; color: var(--dim); }

@media (max-width: 760px) {
    .home-steps ol { grid-template-columns: 1fr; }
    .home-steps li + li { border-left: 0; border-top: 1px solid var(--line); }
    .home-steps li + li a { padding-left: 0; }
    .home-steps a { padding: 16px 0; }
}
</style>
