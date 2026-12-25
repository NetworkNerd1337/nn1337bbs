<!-- Legend of the Crimson Packet: start-up, daily maintenance, town. -->
# start
@art title
@anim dragon 220 2
@if g.day != sys.day
@set g.day = sys.day
@news "|08-=- |07A new day dawns over the Realm of Netheria |08-=-"
@end
@set t.np = 0
@set t.i = 1
@while t.i <= 200 and ptop("exp", t.i) > 0
@if pget(ptop("exp", t.i), "init") == 1
@set t.np += 1
@end
@set t.i += 1
@end
@if g.purged > 0
|08        {t.np} warrior(s) · |04the Packet has been purged |12{g.purged}|04x · Last hero: |12{g.hero}
@else
|08        A door game for |07{sys.bbs}|08 · {t.np} warrior(s) · |04the Packet lives
@end
        |02(|10E|02)nter the realm   (|10I|02)nstructions   (|10L|02)ist warriors   (|10Q|02)uit
        |02Your choice, traveller? |07\
@menu
E -> enter
ENTER -> enter
I -> call help
L -> call list
Q -> exit
@end
@goto start

# help
@cls
|12  The Legend
---
|07  Long ago the Realm of Netheria hummed with clean signal. Then came the
|07  |12Crimson Packet|07 - a single malformed datagram that would not die. It
|07  ate routes, corrupted daemons and grew scales of stolen bytes, until it
|07  took the shape of a great red dragon coiled around the backbone itself.

|07  Children vanish from the town of |10Backbone|07 (it eats the young processes
|07  first). Warriors are needed. You are, regrettably, what showed up.

|10  How to play
---
|07  * Each day you get a number of |15forest fights|07. Kill things, take their
|07    gold, earn experience.
|07  * Spend gold on better |15weapons|07 and |15armour|07; bank what you can't spend -
|07    gold on hand is lost when you die, and other warriors can rob you
|07    while you sleep unless you take a room at the inn.
|07  * When you have enough experience, challenge your |15master|07 in the
|07    training hall to gain a level. There are 12 levels.
|07  * At level 12, search the forest for the lair of the Packet.
|07  * If you die, you are out until the next day (days roll over at 00:00 UTC).
@pause
@cls
|10  Things nobody tells you
---
|07  * |15Callings.|07 Each has one skill, usable a few times a day in a fight:
|07    Brute Forcer - |15Dictionary Attack|07 (triple damage); Cryptomancer -
|07    |15Decrypt|07 (strike and mend yourself); Phreaker - |15Backdoor|07 (double
|07    damage, double loot). You get more uses as you gain levels.
|07  * |15The Patch Clinic|07 heals you for gold; the price per hit point rises
|07    with your level. You are healed in full each new day.
|07  * |15Gigabit Gems|07 turn up in the forest. Baud at the inn trades two of
|07    them for a permanent boost to hit points, strength or defence.
|07  * |15The inn|07 also has Trixie and Modem Mike, each good for one visit a
|07    day, and rooms. Take a room and nobody can attack you in your sleep.
|07  * |15Player fights.|07 You may ambush three sleeping warriors a day. Win
|07    and you take the gold they carry; lose and they take yours.
|07  * |15The bank|07 pays two percent a day, up to a limit that grows with you.
|07  * In menus, the capital letter in brackets is the key. |15ENTER|07 picks the
|07    obvious thing: attack in a fight, leave in a shop.
@pause
@return

# enter
@if init == 0
@goto newplayer
@end
@call newday
@if alive == 0
@goto stilldead
@end
@goto town

# newplayer
@cls
|10  A stranger walks into Backbone...
---
|07  The gate guard looks you up and down. "Name's on the manifest: |15{u.name}|07.
|07  And what exactly is it you |15do|07?"

   |02(|10B|02)rute Forcer   |08- hits hard. Skill: |07Dictionary Attack|08 (triple damage)
   |02(|10C|02)ryptomancer   |08- bends maths. Skill: |07Decrypt|08 (strike and mend yourself)
   |02(|10P|02)hreaker       |08- sneaky. Skill: |07Backdoor|08 (double damage, double loot)

  |02Choose your calling: |07\
@key t.k "BCP"
@set cls = iif(t.k == "B", 1, iif(t.k == "C", 2, 3))
@set init = 1
@set lvl = 1
@set mhp = 20
@set hp = 20
@set atk = 10
@set dfn = 1
@set wpn = 1
@set arm = 0
@set gold = 500
@set bank = 0
@set exp = 0
@set gems = 0
@set charm = 1
@set alive = 1
@set day = 0
@set purges = 0 + purges
@news "|10" + u.name + "|02 has arrived in Backbone, clutching a crimping tool."

|07  "Right. Here's a |15Crimping Tool|07 and |14500|07 gold. Try not to die on day one."
@pause
@goto enter

# newday
@if day == sys.day
@return
@end
@set day = sys.day
@set ff = min(20, 15 + purges)
@set pf = 3
@set sk = 1 + lvl // 4
@set flirt = 0
@set bard = 0
@set master = 0
@set said = 0
@set inn = 0
@set t.int = min(int(bank * 0.02), lvl * 5000)
@set bank += t.int
@cls
|14  ░▒▓ A new day in the Realm of Netheria ▓▒░

@if killedby != 0
|12  While you slept, |15{killedby}|12 crept up and deleted you. Your gold is gone.
@set killedby = 0
@end
@if alive == 0
|10  You have been restored from last night's backup. Mind your bits today.
@set alive = 1
@end
@set hp = mhp
|07  You feel refreshed. You have |15{ff}|07 forest fights and |15{pf}|07 player fights today.
@if t.int > 0
|07  The Bit Bank paid you |14{num(t.int)}|07 gold in interest.
@end
@pause
@return

# stilldead
@cls
@art grave
@if killedby != 0
|07  |15{killedby}|07 found you asleep and deleted you. The gold you carried is gone.
@end
|07  You are |12dead|07, {u.name}. The realm will restore you from backup tomorrow
|07  (days roll over at 00:00 UTC). Until then you may only haunt the news.

  |02(|10D|02)aily news   (|10L|02)ist warriors   (|10Q|02)uit to the BBS  |07\
@menu
D -> call news
L -> call list
Q -> exit
@end
@goto stilldead

# calc
@set t.wname = iif(wpn > 0, cell("weapons", wpn, "name"), "Bare Hands")
@set t.watk = iif(wpn > 0, cell("weapons", wpn, "atk"), 0)
@set t.aname = iif(arm > 0, cell("armour", arm, "name"), "Street Clothes")
@set t.adef = iif(arm > 0, cell("armour", arm, "def"), 0)
@set t.cname = iif(cls == 1, "Brute Forcer", iif(cls == 2, "Cryptomancer", "Phreaker"))
@set t.need = iif(lvl < 12, cell("masters", lvl, "need"), 0)
@set t.sname = iif(cls == 1, "Dictionary Attack", iif(cls == 2, "Decrypt", "Backdoor"))
@return

# town
@if alive == 0
@goto stilldead
@end
@set t.infor = 0
@cls
@art town
@call calc
  |02(|10F|02)orest of Dark Fiber           (|10S|02)laughter other warriors
  |02(|10K|02)arl's Kernel Weaponry         (|10A|02)nnie's Firewall Armour
  |02(|10H|02)ealer's Patch Clinic          (|10V|02)iew your stats
  |02(|10I|02)nn - The Dropped Packet       (|10T|02)raining hall
  |02(|10Y|02)e Olde Bit Bank               (|10L|02)ist warriors
  |02(|10D|02)aily news                     (|10M|02)ake an announcement
  |02(|10Q|02)uit to the BBS                (|10?|02) How to play

  |08HP |07(|10{num(hp)}|07/|10{num(mhp)}|07)  |08Gold |14{num(gold)}  |08Fights |15{ff}  |08Level |15{lvl}
@if lvl >= 12
  |08Experience |15{num(exp)}|08 - nothing left to learn. The Packet waits in the forest.
@elif exp >= t.need
  |08Experience |15{num(exp)}|08 of |15{num(t.need)}|08 - |14your master will see you now.
@else
  |08Experience |15{num(exp)}|08 of |15{num(t.need)}|08 needed to challenge your master
@end
  |02The Town of Backbone - your command? |07\
@menu
F -> forest
S -> slaughter
K -> weapons
A -> armour
H -> healer
V -> call stats
I -> inn
T -> train
Y -> bank
L -> call list
D -> call news
M -> announce
? -> call help
Q -> quit
@end
@goto town

# stats
@cls
@call calc
|10  {u.name}|02's stats |08- level {lvl} {t.cname}
---
  |02Hit points    : |10{num(hp)}|02 of |10{num(mhp)}
  |02Strength      : |15{pad(num(atk), 16)}|02Defence        : |15{num(dfn)}
  |02Weapon        : |15{t.wname} |08(+{num(t.watk)})
  |02Armour        : |15{t.aname} |08(+{num(t.adef)})
  |02Skill         : |15{t.sname}|08 ({sk} left today)
  |02Experience    : |15{num(exp)}{iif(lvl < 12, "|08 (master at " + num(t.need) + ")", "")}
  |02Gold on hand  : |14{pad(num(gold), 16)}|02In the bank    : |14{num(bank)}
  |02Gems          : |13{pad(str(gems), 16)}|02Charm          : |15{charm}
  |02Forest fights : |15{pad(str(ff), 16)}|02Player fights  : |15{pf}
  |02Kills         : |15{pad(num(kills), 16)}|02Warriors slain : |15{pkills}
  |02Packets purged: |12{purges}
---
@pause
@return

# quit
@cls
@if inn == 1
|07  You climb the stairs to your room at the Dropped Packet and bolt the door.
|08  (Nobody can attack you while you sleep there.)
@else
|07  You find a quiet spot behind the server racks and curl up in the cable trays.
|08  (Warriors without a room at the inn can be attacked while they sleep.)
@end

|02  Farewell, {u.name}. The Packet will still be here tomorrow.
@exit
