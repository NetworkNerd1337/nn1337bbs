<!-- The Forest of Dark Fiber: hunting, random events, and the road to the lair. -->
# forest
@if alive == 0
@goto stilldead
@end
@set t.infor = 1
@cls
@art forest
  |02(|10L|02)ook for something to kill     (|10H|02)ealer's Patch Clinic
  |02(|10V|02)iew your stats                (|10R|02)eturn to town
@if lvl >= 12
  |04(|12S|04)earch for the lair of the Crimson Packet
@end

  |08HP |07(|10{num(hp)}|07/|10{num(mhp)}|07)  |08Gold |14{num(gold)}  |08Forest fights left |15{ff}
  |02The Forest of Dark Fiber - your command? |07\
@menu
L -> hunt
ENTER -> hunt
H -> healer
V -> call stats
R -> town
S -> search
@end
@goto forest

# hunt
@if ff <= 0
  |08You are far too tired to fight any more today. Come back tomorrow.
@pause
@goto forest
@end
@set ff -= 1
@if chance(14)
@goto event
@end
@set t.row = (lvl - 1) * 5 + rand(1, 5)
@set t.ename = cell("monsters", t.row, "name")
@set t.ewpn = cell("monsters", t.row, "weapon")
@set t.ehp = cell("monsters", t.row, "hp")
@set t.eatk = cell("monsters", t.row, "atk")
@set t.egold = cell("monsters", t.row, "gold")
@set t.eexp = cell("monsters", t.row, "exp")
@set t.ftype = 1
@cls
|12  ** FIGHT **
---
  |07You have encountered |15{t.ename}|07, armed with |15{t.ewpn}|07!
@if chance(20)
  |08It gets the jump on you!
@call calc
@set t.pow = atk + t.watk
@set t.block = int((dfn + t.adef) / 2)
@goto fight_enemy
@end
@goto fight

# event
@cls
@set t.e = rand(1, 6)
|14  ** SOMETHING HAPPENS **
---
@if t.e == 1
@set t.n = rand(1, 2)
@set gems += t.n
  |07You trip over a dead router half-buried in the leaf litter. Inside its
  |07cracked case you find |13{t.n} Gigabit Gem(s)|07!
@elif t.e == 2
@set t.n = lvl * lvl * rand(40, 120)
@set gold += t.n
  |07A cache of cold wallets, abandoned by some long-dead miner. You pry one
  |07open and pocket |14{num(t.n)}|07 gold.
@elif t.e == 3
@set hp = mhp
  |07An old |11wandering sysop|07 shuffles out of the mist, muttering about uptime.
  |07He looks at you, sighs, and applies a hotfix. |10You are fully healed.
@elif t.e == 4
@set ff += 2
@set charm += 1
  |07A |13lost packet|07 flutters past, TTL nearly spent. You route it gently home.
  |07It chimes with gratitude. |10You gain 2 forest fights and a point of charm.
@elif t.e == 5
@goto gambler
@else
@goto terminal
@end
@pause
@goto forest

# gambler
  |07A |14rogue DHCP server|07 squats on a stump, shuffling leases.
  |07"Double or nothing, friend. Half your purse on one coin flip?"

  |02Take the bet? (|10Y|02/|10N|02) |07\
@key t.k "YN"
@if t.k == "N"
  |08"Suit yourself." It goes back to handing out addresses nobody asked for.
@elif gold < 2
  |08It looks at your empty purse. "Half of nothing. Even I can't lease that."
@else
@set t.n = int(gold / 2)
@if chance(48)
@set gold += t.n
  |10The coin lands lease-side up! You win |14{num(t.n)}|10 gold.
@else
@set gold -= t.n
  |12The coin lands on its edge, then falls the wrong way. You lose |14{num(t.n)}|12 gold.
@end
@end
@pause
@goto forest

# terminal
  |07In a clearing stands an |10abandoned terminal|07, cursor still blinking.

  |10  C:\> |07_

  |07It grants one wish to whoever types the right thing. You may ask for:
  |02(|10H|02)ardiness   (|10S|02)trength   (|10G|02)old   |07\
@key t.k "HSG"
@if t.k == "H"
@set mhp += lvl * 2
@set hp += lvl * 2
  |10The terminal hums. Your maximum hit points rise by {lvl * 2}.
@elif t.k == "S"
@set atk += lvl
  |10The terminal hums. Your strength rises by {lvl}.
@else
@set t.n = lvl * lvl * 150
@set gold += t.n
  |10The floppy drive coughs up |14{num(t.n)}|10 gold.
@end
@pause
@goto forest

# search
@if lvl < 12
@goto forest
@end
@if ff <= 0
  |08You are too tired to go looking for certain death today.
@pause
@goto forest
@end
@set ff -= 1
@cls
  |07You push deeper into the forest than the maps go. The fiber overhead
  |07glows a dull, arterial red...
@delay 900
@if chance(40)
@goto lair
@end

  |08...but the trail goes cold. The Packet has re-routed itself. Try again.
@pause
@goto forest

# lair
@cls
@art lair
@fx shake
|12  You have found the lair of the CRIMSON PACKET.

  |07It uncoils from the trunk line, scales rattling like a hard disk dying.
  |07Ten thousand stolen bytes regard you through one yellow eye.

  |04"I AM EVERY FRAME YOU EVER DROPPED," |07it says.

  |02(|10F|02)ight   (|10R|02)un away, very fast   |07\
@key t.k "FR"
@if t.k == "R"
  |08You run. Nobody will ever know. Except you. And it.
@pause
@goto forest
@end
@set t.ename = "The Crimson Packet"
@set t.ewpn = "a jaw full of jagged opcodes"
@set t.ehp = 12000
@set t.eatk = 1700
@set t.ftype = 3
@goto fight

# won_dragon
@cls
@anim purge 240 1
@fx flash:15
@set purges += 1
@set g.purged += 1
@set g.hero = u.name
@news "|14*** |15" + u.name + "|14 HAS PURGED THE CRIMSON PACKET! The realm is free! ***"

|14  The Crimson Packet shudders, fragments, and is finally - mercifully - dropped.

  |07Across Netheria, pings come back. Routes converge. Somewhere a child
  |07process is returned to its parent. You have saved the realm, {u.name}.

  |07The townsfolk carve your name into the hall of fame, and then, because
  |07legends need a sequel, you wake at the town gate - a novice again, but
  |07wiser. |08(You keep your gems and charm, and start with better stats.)
@set lvl = 1
@set mhp = 20 + purges * 5
@set hp = mhp
@set atk = 10 + purges * 2
@set dfn = 1 + purges
@set wpn = 1
@set arm = 0
@set gold = 500
@set bank = 0
@set exp = 0
@set sk = 1
@set charm += 5
@pause
@goto town
