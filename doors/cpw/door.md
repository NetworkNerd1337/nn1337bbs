---
name: Crimson Packet Wars
id: cpw
version: 1.1
author: NN1337 BBS
description: Trade and raid across the Net. Break the Hive.
entry: start
---

# Crimson Packet Wars (CPW)

A daily-turn trading and combat game for many players, written entirely in this board's DoorScript.
You fly a rig across a fixed map of 99 nodes, buy low and sell high at exchanges whose stock everybody
shares, arm yourself with daemons, hold nodes, raid other pilots and lay siege to the Hive.

    scenes/main.md     start-up, daily upkeep, new pilots, help, the node display and command prompt
    scenes/move.md     moving, the autopilot, what happens on arrival, scanning, the computer
    scenes/trade.md    exchanges (shared stock and prices)
    scenes/core.md     the Core Exchange: rigs, slots, daemons, shields, scanner, bank
    scenes/war.md      one battle rule for rogues, blockades, other pilots and the Hive
    scenes/info.md     pilot sheet, rankings, news
    data/net.md        the map + autopilot table (generated: bin/make-cpw-data.php)
    data/gear.md       rigs, rogues, ranks
    art/               generated: bin/make-cpw-art.php

Shared state lives in packed strings, because DoorScript has no arrays: `g.stk` holds 3 four-digit
stock levels for each of the 99 nodes and `g.dep` holds an owner id (5 digits) and a daemon count
(6 digits) for each node. The `stk_*` and `dep_*` scenes read and write one field.

Player variables: init loc prev cr bank rig holds cb cc ck dmn shd turns day seen scan kills purges
worth last pod podby.   Globals: g.init g.day g.stk g.dep g.hnode g.hive g.hmax g.purged g.hero
