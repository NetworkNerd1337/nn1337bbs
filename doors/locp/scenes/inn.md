<!-- The Dropped Packet Inn: bartender (gems), barmaid (charm), bard (daily boon), rooms (PvP safety). -->
# inn
@cls
@art inn
  |02(|10T|02)alk to Baud the bartender     (|10F|02)lirt with Trixie
  |02(|10H|02)ear Modem Mike, the bard      (|10G|02)et a room for the night
  |02(|10V|02)iew your stats                (|10R|02)eturn to town

  |02The Dropped Packet Inn - your command? |07\
@menu
T -> bartender
F -> flirt
H -> bard
G -> room
V -> call stats
R -> town
ENTER -> town
@end
@goto inn

# bartender
@cls
|14  Baud the Bartender
---
  |07Baud polishes a mug with a lint-free wipe. "Gems, friend. I collect 'em.
  |07Two |13Gigabit Gems|07 and I'll pour you something that'll change your life."

  |07You have |13{gems}|07 gem(s).

@if gems < 2
  |08"Come back when you've got two."
@pause
@goto inn
@end
  |02(|10H|02)it points +{lvl * 3}   (|10S|02)trength +{lvl}   (|10D|02)efence +{lvl}   (|10N|02)othing |07\
@key t.k "HSDN"
@if t.k == "N"
@goto inn
@end
@set gems -= 2
@if t.k == "H"
@set mhp += lvl * 3
@set hp += lvl * 3
  |10A pint of Checksum Stout. You feel sturdier.
@elif t.k == "S"
@set atk += lvl
  |10A shot of Overclock. Your arms hum.
@else
@set dfn += lvl
  |10A mug of Hardened Kernel. Your skin thickens.
@end
@pause
@goto bartender

# flirt
@cls
|13  Trixie
---
@if flirt == 1
  |07Trixie is busy re-terminating the jukebox. "Once a day, sweetie."
@pause
@goto inn
@end
@set flirt = 1
  |07Trixie, the inn's terminal operator, has a soldering iron behind one ear.

@set t.r = rand(1, 10) + charm
@if t.r <= 5
  |07You say something about her "nice form factor". She routes a drink into
  |07your lap. |08(Nothing gained. Dignity lost.)
@elif t.r <= 10
@set t.x = lvl * lvl * 5
@set exp += t.x
  |07You ask about her favourite baud rate. She laughs - actually laughs.
  |10You gain {num(t.x)} experience and feel a little more charming.
@set charm += 1
@elif t.r <= 18
@set t.x = lvl * lvl * 20
@set exp += t.x
@set charm += 1
  |07You talk null modems until closing time. She writes her node number on
  |07your hand. |10You gain {num(t.x)} experience and a point of charm.
@else
@set t.x = lvl * lvl * 60
@set exp += t.x
@set hp = mhp
  |07Trixie drags you up to the roof to watch the uplinks blink. It is, by
  |07some distance, the best evening of your life.
  |10You gain {num(t.x)} experience and are fully healed.
@news "|13" + u.name + "|05 was seen on the inn roof with Trixie, watching the uplinks."
@end
@pause
@goto inn

# bard
@cls
|11  Modem Mike, the Bard
---
@if bard == 1
  |07Mike's handset is back on the cradle. "One song a day, pal. Union rules."
@pause
@goto inn
@end
@set bard = 1
  |07Mike cups a telephone handset to his mouth and whistles a perfect carrier
  |07tone, then launches into song:

@anim modem 140 2
@set t.r = rand(1, 4)
@if t.r == 1
  |03   "Oh the packets went out and they never came back,
  |03    and the sysop he wept by the nineteen-inch rack..."
@set ff += 3
  |10The sad song stirs your blood. You gain 3 forest fights.
@elif t.r == 2
  |03   "Fourteen-four, twenty-eight-eight, fifty-six K and then,
  |03    the phone bill arrived and I'll never dial again..."
@set t.x = lvl * lvl * 100
@set gold += t.x
  |10The crowd throws coins; some bounce your way. You pocket {num(t.x)} gold.
@elif t.r == 3
  |03   "A warrior strode out with a crimp in his hand,
  |03    to purge the red Packet that poisons the land..."
@set hp = mhp
  |10The ballad restores you. You are fully healed.
@else
  |03   "ATDT my darling, ATH when we part,
  |03    you'll always be carrier-detect in my heart..."
@set charm += 1
  |10It is hauntingly beautiful. You gain a point of charm.
@end
@pause
@goto inn

# room
@set t.cost = lvl * lvl * 50
@cls
|14  Rooms
---
  |07"A room is |14{num(t.cost)}|07 gold at your level," says Baud. "Door locks, air gap,
  |07the works. Nobody can touch you till morning."

@if gold < t.cost
  |12You cannot afford it. It's the cable trays for you tonight.
@pause
@goto inn
@end
  |02Take the room and turn in for the night? (|10Y|02/|10N|02) |07\
@key t.k "YN"
@if t.k == "N"
@goto inn
@end
@set gold -= t.cost
@set inn = 1

  |10You bolt the door, pull the Ethernet out of the wall, and sleep soundly.
@pause
@exit
