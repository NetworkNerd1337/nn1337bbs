---
name: Legend of the Crimson Packet
id: locp
version: 1.2
author: NN1337 BBS
description: Fantasy RPG. Hunt malware in the Dark Fiber Forest. Purge the Packet.
entry: start
---

# Legend of the Crimson Packet (LoCP)

A daily-turn text RPG in the tradition of the great BBS door games, written entirely in this
board's DoorScript. It is also the reference "big" door: everything it does, your door can do.

    scenes/main.md     start-up, daily maintenance, new players, the town, stats
    scenes/forest.md   the forest, random events, the hunt for the Crimson Packet
    scenes/fight.md    one shared combat engine (monsters, masters, players, the dragon)
    scenes/town.md     weapon and armour shops, healer, bank
    scenes/inn.md      The Dropped Packet Inn
    scenes/people.md   training hall, warrior list, player-vs-player, news
    data/gear.md       weapons + armour          data/foes.md   monsters + masters
    art/               title, lair and animations (see bin/make-locp-art.php) + hand-drawn screens

Player variables: init cls lvl hp mhp atk dfn wpn arm gold bank exp gems ff pf sk alive day
inn charm kills pkills purges flirt bard master said killedby.   Globals: g.day g.purged g.hero
