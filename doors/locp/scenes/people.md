<!-- Training hall, warrior list, player-vs-player, news. -->
# train
@cls
@call calc
|14  The Training Hall
---
@if lvl >= 12
  |07The hall is empty. A note is pinned to the door: |15"There is nothing more
  |15we can teach you. The forest is waiting. - Root"
@pause
@goto town
@end
@set t.mname = cell("masters", lvl, "name")
  |07Your master is |15{t.mname}|07.
  |07You have |15{num(exp)}|07 experience; you need |15{num(t.need)}|07 to challenge.

  |02(|10Q|02)uestion your master   (|10A|02)ttack your master   (|10R|02)eturn to town
  |02The Training Hall - your command? |07\
@menu
Q -> train_ask
A -> train_fight
R -> town
ENTER -> town
@end
@goto train

# train_ask
@if exp >= t.need
  |07{t.mname} nods slowly. |10"You are ready. Whenever you have the nerve."
@else
  |07{t.mname} shakes their head. |12"You need {num(t.need - exp)} more experience.
  |12Go and break something in the forest."
@end
@pause
@goto train

# train_fight
@if exp < t.need
  |12"You are not ready," says {t.mname}, without even standing up.
@pause
@goto train
@end
@if master == 1
  |08Your master has already flattened you once today. Come back tomorrow.
@pause
@goto train
@end
@cls
|12  ** CHALLENGE **
---
  |07You step into the ring with |15{t.mname}|07.
  |11"{cell("masters", lvl, "quote")}"
@set t.ename = t.mname
@set t.ewpn = "a lifetime of experience"
@set t.ehp = cell("masters", lvl, "hp")
@set t.eatk = cell("masters", lvl, "atk")
@set t.ftype = 2
@goto fight

# won_master
@cls
@anim levelup 110 1
@fx flash:14
@set lvl += 1
@set mhp = int(mhp * 1.6) + 10
@set atk = int(atk * 1.5) + 5
@set dfn = int(dfn * 1.5) + 3
@set hp = mhp
@set sk = 1 + lvl // 4
@news "|10" + u.name + "|02 bested " + t.ename + " and is now level |10" + lvl + "|02."

|14  {t.ename} bows. "I have nothing left to teach you."

  |10You are now level {lvl}!
  |07Hit points |15{num(mhp)}|07   Strength |15{num(atk)}|07   Defence |15{num(dfn)}
@if lvl == 12
  |12You are a master yourself now. Search the forest for the Crimson Packet.
@end
@pause
@goto town

# list
@cls
|14  Warriors of Netheria
---
|03  {pad("Name", 22)}{pad("Level", 7)}{pad("Calling", 14)}{pad("Status", 9)}{lpad("Experience", 13)}  Purges
@set t.i = 1
@set t.shown = 0
@while t.i <= 60 and t.shown < 18 and ptop("exp", t.i) > 0
@set t.id = ptop("exp", t.i)
@if pget(t.id, "init") == 1
@set t.shown += 1
@set t.c = pget(t.id, "cls")
  |10{pad(pname(t.id), 22)}|07{pad(str(pget(t.id, "lvl")), 7)}{pad(iif(t.c == 1, "Brute Forcer", iif(t.c == 2, "Cryptomancer", "Phreaker")), 14)}{iif(pget(t.id, "alive") == 1, "|10Alive    ", "|12Dead     ")}|07{lpad(num(pget(t.id, "exp")), 13)}  |12{pget(t.id, "purges")}
@end
@set t.i += 1
@end
@if t.shown == 0
  |08No warrior has entered the realm yet. Be the first: |10E|08 on the title screen.
@end
---
@pause
@return

# news
@cls
|14  The Daily Datagram |08- news of the realm
---
@shownews 18
---
@pause
@return

# announce
@if said == 1
  |08The town crier has heard enough from you today.
@pause
@goto town
@end
  |07The town crier holds out a hand for your message.
  |02Say what? (ENTER = never mind)
  |10> |07\
@input t.msg 56
@if len(t.msg) > 0
@set said = 1
@news "|11" + u.name + "|03 says: |07" + t.msg
  |10The crier clears his throat and bellows it across the square.
@pause
@end
@goto town

# slaughter
@cls
|12  Slaughter Other Warriors
---
@if pf <= 0
  |08You have no player fights left today.
@pause
@goto town
@end
  |07Warriors asleep in the open (those at the inn are safe, as are novices
  |07more than one level below you):

@set t.i = 1
@set t.found = 0
@while t.i <= 40 and ptop("exp", t.i) > 0
@set t.id = ptop("exp", t.i)
@if t.id != u.id and pget(t.id, "init") == 1 and pget(t.id, "alive") == 1 and pget(t.id, "inn") == 0 and pget(t.id, "lvl") >= lvl - 1
@set t.found += 1
  |15{lpad(str(t.found), 3)}  |10{pad(pname(t.id), 24)}|07level {pget(t.id, "lvl")}
@end
@set t.i += 1
@end
@if t.found == 0
  |08Nobody. The fields are empty tonight.
@pause
@goto town
@end

  |08You have |15{pf}|08 player fight(s) left today.
  |02Attack whom? Number or name (ENTER = nobody) |07\
@input t.who 20
@if len(t.who) == 0
@goto town
@end
@set t.eid = 0
@set t.n = int(t.who)
@if t.n >= 1 and t.n <= t.found and str(t.n) == t.who
@set t.i = 1
@set t.c = 0
@while t.i <= 40 and ptop("exp", t.i) > 0 and t.eid == 0
@set t.id = ptop("exp", t.i)
@if t.id != u.id and pget(t.id, "init") == 1 and pget(t.id, "alive") == 1 and pget(t.id, "inn") == 0 and pget(t.id, "lvl") >= lvl - 1
@set t.c += 1
@if t.c == t.n
@set t.eid = t.id
@end
@end
@set t.i += 1
@end
@else
@set t.eid = pfind(t.who)
@end
@if t.eid == 0 or t.eid == u.id or pget(t.eid, "init") != 1 or pget(t.eid, "alive") != 1 or pget(t.eid, "inn") == 1 or pget(t.eid, "lvl") < lvl - 1
  |12You cannot find anyone like that sleeping in the open.
@pause
@goto town
@end
@set t.ename = pname(t.eid)
  |02Ambush |15{t.ename}|02, level {pget(t.eid, "lvl")}? (|10Y|02/|10N|02) |07\
@key t.k "YN"
@if t.k == "N"
@goto town
@end
@if pget(t.eid, "alive") != 1 or pget(t.eid, "inn") == 1
  |12Too late - {t.ename} is no longer there.
@pause
@goto town
@end
@set pf -= 1
@set t.ew = pget(t.eid, "wpn")
@set t.ewpn = iif(t.ew > 0, lower(cell("weapons", t.ew, "name")), "bare fists")
@set t.ehp = pget(t.eid, "mhp")
@set t.eatk = pget(t.eid, "atk") + iif(t.ew > 0, cell("weapons", t.ew, "atk"), 0)
@set t.ftype = 4
@cls
|12  ** AMBUSH **
---
  |07You creep up on |15{t.ename}|07, snoring in a nest of patch cables...
  |07They wake, grab their {t.ewpn}, and it is on.
@goto fight

# won_player
@set t.g = pget(t.eid, "gold")
@set t.x = pget(t.eid, "lvl") * pget(t.eid, "lvl") * 40
@set gold += t.g
@set exp += t.x
@set pkills += 1
@set t.z = pset(t.eid, "gold", 0)
@set t.z = pset(t.eid, "alive", 0)
@set t.z = pset(t.eid, "killedby", u.name)
@news "|12" + u.name + "|04 murdered |12" + t.ename + "|04 in their sleep and took their gold."

  |10You have slain {t.ename}!
  |07You loot |14{num(t.g)}|07 gold from the body and gain |15{num(t.x)}|07 experience.
@pause
@goto town
