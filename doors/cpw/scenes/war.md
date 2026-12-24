<!-- Fighting. One rule decides every battle; rogues, blockades, raids and the Hive all use it. -->

<!-- t.atk daemons at t.odds percent against t.def defenders -> t.win, t.killed (theirs), t.lost (yours). -->
# battle
@set t.pow = int(t.atk * t.odds * rand(85, 115) / 10000)
@if t.pow >= t.def
@set t.win = 1
@set t.killed = t.def
@set t.lost = min(t.atk, int(t.def * rand(60, 95) / t.odds))
@else
@set t.win = 0
@set t.killed = t.pow
@set t.lost = t.atk
@end
@return

<!-- Ask how many daemons to send: t.atk (0 = changed their mind). -->
# commit
@if dmn <= 0
@set t.atk = 0
  |12You have no daemons to send.
@return
@end
  |03Send how many of your {num(dmn)} daemons? |08[{num(dmn)}]|14: |07\
@input t.s 7
@set t.atk = iif(len(t.s) == 0, dmn, min(dmn, int(t.s)))
@return

<!-- The enemy hits back for t.hit. Shields take it first, then daemons; if neither holds, the rig is lost. -->
# strike
@set t.wreck = 0
@if t.hit <= 0
@return
@end
@set t.sh = min(shd, t.hit)
@set shd -= t.sh
@set t.dl = min(dmn, t.hit - t.sh)
@set dmn -= t.dl
@fx shake
  |12They hit back: {num(t.sh)} shield points and {num(t.dl)} daemons gone.
@if t.hit > t.sh + t.dl
@set t.wreck = 1
@end
@return

# wrecked
@anim boom 110 1
@set t.amt = cr // 10
@set cr -= t.amt
@set cb = 0
@set cc = 0
@set ck = 0
@set dmn = 0
@set shd = 0
@set loc = 1
@set prev = 1
@set t.dest = 0

|12  Your rig comes apart. The payload is gone, and {num(t.amt)} credits with it.
|07  A Backbone patrol tows the frame to the Core. You still have the frame.
@news "|12" + u.name + "|04 was shredded by " + t.who + "|04 and towed home."
@pause
@cls
@goto node

# rogue
@set t.r = rand(1, rows("rogues"))
@set t.rname = cell("rogues", t.r, "name")
@set t.en = rand(8, 30) * t.zone * t.zone * (1 + rig)

|12  Ambush - |15{t.rname}|12 drops out of the noise with {num(t.en)} daemons.
|08  {cell("rogues", t.r, "line")}
@goto rogue_menu

# rogue_menu
  |08It has {num(t.en)} daemons. You have {num(dmn)} and {num(shd)} shield points.
  |03(|11A|03)ttack   (|11F|03)lee   (|11B|03)ribe it with {num(t.en * 15)} cr |14: |07\
@menu
A -> rogue_attack
ENTER -> rogue_attack
F -> rogue_flee
B -> rogue_bribe
@end
@goto rogue_menu

# rogue_attack
@call commit
@if t.atk <= 0
@goto rogue_menu
@end
@set t.def = t.en
@set t.odds = cell("rigs", rig, "odds")
@call battle
@set dmn -= t.lost
@if t.win == 1
@set t.amt = t.en * rand(40, 70)
@set cr += t.amt
@set kills += 1
  |10Your daemons tear it apart for the loss of {num(t.lost)}. Bounty: |15{num(t.amt)}|10 credits.
@goto node
@end
@set t.en -= t.killed
  |12Your {num(t.atk)} daemons take {num(t.killed)} of them along, and are gone. {num(t.en)} remain.
@set t.hit = t.en // 3
@goto rogue_hit

# rogue_hit
@call strike
@if t.wreck == 1
@set t.who = t.rname
@goto wrecked
@end
@goto rogue_menu

# rogue_flee
@if chance(60)
@set t.x = loc
@set loc = prev
@set prev = t.x
  |10You throw the rig back down the link you came in on.
@goto node
@end
  |12It is faster than you are.
@set t.hit = t.en // 3
@goto rogue_hit

# rogue_bribe
@if cr < t.en * 15
  |12It wants {num(t.en * 15)} credits. You have {num(cr)}.
@goto rogue_menu
@end
@set cr -= t.en * 15
  |08You pay. It lets you pass, and keeps your address.
@goto node

<!-- Somebody else's daemons hold this node (t.own, t.cnt set by arrive). -->
# blockade

|12  {num(t.cnt)} daemons belonging to |15{pname(t.own)}|12 hold this node.
@goto blockade_menu

# blockade_menu
  |03(|11A|03)ttack   (|11R|03)etreat   |08[you: {num(dmn)} daemons]|14: |07\
@menu
A -> blockade_attack
R -> blockade_retreat
ENTER -> blockade_retreat
@end
@goto blockade_menu

# blockade_retreat
@if t.inside == 1
  |08You leave them where they are.
@goto prompt
@end
@set t.x = loc
@set loc = prev
@set prev = t.x
  |08You back out the way you came.
@goto node

# blockade_attack
@call commit
@if t.atk <= 0
@goto blockade_menu
@end
@set t.n = loc
@call dep_get
@set t.def = t.cnt
@set t.odds = cell("rigs", rig, "odds")
@call battle
@set dmn -= t.lost
@if t.win == 1
@set t.who = pname(t.own)
@set t.cnt = 0
@call dep_set
@set kills += 1
  |10The blockade breaks for the loss of {num(t.lost)} of your daemons. The node is open.
@news "|11" + u.name + "|03 broke |15" + t.who + "|03's blockade of node " + loc + "."
@goto node
@end
@set t.cnt -= t.killed
@call dep_set
  |12Your {num(t.atk)} daemons kill {num(t.killed)} and are wiped out. {num(t.cnt)} still hold the node.
@goto blockade_menu

# deploy
@if cell("nodes", loc, "zone") == 0
  |12The Backbone patrols allow no blockades here.
@goto prompt
@end
@set t.n = loc
@call dep_get
@if t.cnt > 0 and t.own != u.id
  |12{num(t.cnt)} daemons belonging to {pname(t.own)} hold this node.|08 Break them first (|15A|08).
@goto prompt
@end
  |07You have |15{num(t.cnt)}|07 daemons on guard here and |15{num(dmn)}|07 aboard.
  |03(|11L|03)eave some   (|11T|03)ake some back   (|11Q|03)uit |14: |07\
@menu
L -> deploy_leave
T -> deploy_take
Q -> prompt
ENTER -> prompt
@end
@goto prompt

# deploy_leave
@if dmn <= 0
  |12You have none aboard.
@goto prompt
@end
  |03Leave how many? |08[{num(dmn)}]|14: |07\
@input t.s 7
@set t.amt = iif(len(t.s) == 0, dmn, min(dmn, int(t.s)))
@set t.amt = min(t.amt, 999999 - t.cnt)
@if t.amt > 0
@set dmn -= t.amt
@set t.cnt += t.amt
@set t.own = u.id
@call dep_set
  |10{num(t.amt)} daemons dig in. Nobody passes node {loc} without beating {num(t.cnt)} of them.
@if t.cnt == t.amt
@news "|11" + u.name + "|03 has blockaded node " + loc + "."
@end
@end
@goto prompt

# deploy_take
@set t.max = min(t.cnt, cell("rigs", rig, "maxd") - dmn)
@if t.cnt <= 0
  |12You have none here.
@goto prompt
@elif t.max <= 0
  |12Your rig has no room for them.
@goto prompt
@end
  |03Take back how many? |08[{num(t.max)}]|14: |07\
@input t.s 7
@set t.amt = iif(len(t.s) == 0, t.max, min(t.max, int(t.s)))
@if t.amt > 0
@set dmn += t.amt
@set t.cnt -= t.amt
@call dep_set
  |10{num(t.amt)} daemons come back aboard.
@end
@goto prompt

# attack
@if loc == g.hnode
@goto hive
@end
@if cell("nodes", loc, "zone") == 0
  |12The Backbone patrols would have your rig in pieces before you finished.
@goto prompt
@end
@set t.n = loc
@call dep_get
@if t.cnt > 0 and t.own != u.id
@set t.inside = 1
@goto blockade
@end
@set t.i = 1
@set t.found = 0
@while t.i <= 40 and ptop("worth", t.i) > 0
@set t.id = ptop("worth", t.i)
@if t.id != u.id and pget(t.id, "init") == 1 and pget(t.id, "loc") == loc
@set t.found += 1
  |15{lpad(str(t.found), 3)}  |07{pad(pname(t.id), 22)}|08{pad(cell("rigs", pget(t.id, "rig"), "name"), 18)}{iif(sys.time - pget(t.id, "last") < 900, "|10pilot aboard", "|12drifting")}
@end
@set t.i += 1
@end
@if t.found == 0
  |08There is no other rig in this node.
@goto prompt
@end
  |03Raid which rig? |08(number, ENTER to cancel)|14: |07\
@input t.s 3
@set t.pick = int(t.s)
@if t.pick < 1 or t.pick > t.found
@goto prompt
@end
@set t.i = 1
@set t.found = 0
@set t.eid = 0
@while t.i <= 40 and ptop("worth", t.i) > 0
@set t.id = ptop("worth", t.i)
@if t.id != u.id and pget(t.id, "init") == 1 and pget(t.id, "loc") == loc
@set t.found += 1
@if t.found == t.pick
@set t.eid = t.id
@end
@end
@set t.i += 1
@end
@if t.eid == 0
@goto prompt
@end
@set t.ename = pname(t.eid)
@if sys.time - pget(t.eid, "last") < 900
  |12{t.ename} is at the controls and slides away.|08 Only drifting rigs can be raided.
@goto prompt
@elif turns <= 0
  |12You are out of turns for today.
@goto prompt
@end
@call commit
@if t.atk <= 0
@goto prompt
@end
@set turns -= 1
@set t.ed = pget(t.eid, "dmn")
@set t.es = pget(t.eid, "shd")
@set t.def = t.ed + t.es * 2
@set t.odds = cell("rigs", rig, "odds")
@call battle
@set dmn -= t.lost
@if t.win == 1
@goto raid_won
@end
@set t.x = pset(t.eid, "shd", max(0, t.es - t.killed // 2))
@set t.x = pset(t.eid, "dmn", max(0, t.ed - max(0, t.killed - t.es * 2)))
  |12{t.ename}'s rig holds. Your {num(t.atk)} daemons are gone; you cost them {num(t.killed)} points of defence.
@news "|11" + u.name + "|03 raided |15" + t.ename + "|03's rig in node " + loc + " and was beaten off."
@goto prompt

# raid_won
@set t.amt = pget(t.eid, "cr") // 10
@set t.free = holds - cb - cc - ck
@set t.gk = min(t.free, pget(t.eid, "ck"))
@set t.gc = min(t.free - t.gk, pget(t.eid, "cc"))
@set t.gb = min(t.free - t.gk - t.gc, pget(t.eid, "cb"))
@set ck += t.gk
@set cc += t.gc
@set cb += t.gb
@set cr += t.amt
@set kills += 1
@set t.x = pset(t.eid, "cr", pget(t.eid, "cr") - t.amt)
@set t.x = pset(t.eid, "cb", 0)
@set t.x = pset(t.eid, "cc", 0)
@set t.x = pset(t.eid, "ck", 0)
@set t.x = pset(t.eid, "dmn", 0)
@set t.x = pset(t.eid, "shd", 0)
@set t.x = pset(t.eid, "loc", 1)
@set t.x = pset(t.eid, "prev", 1)
@set t.x = pset(t.eid, "pod", 1)
@set t.x = pset(t.eid, "podby", u.name)
@anim boom 110 1
@fx flash:12
  |10{t.ename}'s rig splits open. You lose {num(t.lost)} daemons and take |15{num(t.amt)}|10 credits
  |10and {t.gk + t.gc + t.gb} slots of payload.
@news "|12" + u.name + "|04 raided |12" + t.ename + "|04's rig in node " + loc + " and left it in pieces."
@goto prompt

# hive
@cls
@art hive

|12  {num(g.hive)}|04 daemons of {num(g.hmax)} still answer to it.
|07  Every one you kill stays dead until tomorrow, and whoever kills the last
|07  takes |14{num(g.hmax * 40)}|07 credits.
@if turns <= 0
  |12You are out of turns for today.
@pause
@cls
@goto node
@end
@call commit
@if t.atk <= 0
@pause
@cls
@goto node
@end
@set turns -= 1
@set t.def = g.hive
@set t.odds = cell("rigs", rig, "odds")
@call battle
@set dmn -= t.lost
@if t.win == 1
@goto hive_won
@end
@set g.hive -= t.killed
  |12Your {num(t.atk)} daemons take {num(t.killed)} of the Hive's with them. {num(g.hive)} remain.
@set t.hit = min(g.hive // 20, 400 * rig)
@call strike
@if t.wreck == 1
@set t.who = "the Hive"
@goto wrecked
@end
@pause
@cls
@goto node

# hive_won
@set t.amt = g.hmax * 40
@set cr += t.amt
@set purges += 1
@set kills += 1
@set g.purged += 1
@set g.hero = u.name
@set g.hmax = min(900000, int(g.hmax * 1.5))
@set g.hive = g.hmax
@anim boom 110 2
@fx flash:15

|14  The last daemon drops. The Hive's lights go out, one eye at a time.
|10  You lost {num(t.lost)} daemons. The exchanges wire you |15{num(t.amt)}|10 credits.
|08  Deep in the dark something begins, patiently, to count itself again.
@news "|14*** |15" + u.name + "|14 HAS BROKEN THE HIVE! *** |08It regrows, " + num(g.hmax) + " strong."
@pause
@cls
@goto node
