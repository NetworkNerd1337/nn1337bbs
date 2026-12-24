<!-- One combat engine for everything. The caller sets t.ename t.ehp t.eatk t.ewpn and t.ftype: -->
<!-- t.ftype 1 = monster, 2 = master, 3 = the Crimson Packet, 4 = another warrior (also t.eid) -->
# fight
@call calc
@set t.pow = atk + t.watk
@set t.block = int((dfn + t.adef) / 2)
@goto fight_round

# fight_round

  |02Your hit points: |10{num(hp)}   |02{t.ename}|02's hit points: |12{num(t.ehp)}

  |02(|10A|02)ttack   (|10S|02)kill: {t.sname} [{sk}]   (|10R|02)un   (|10V|02)iew stats
  |02Your command? |07\
@menu
A -> fight_attack
ENTER -> fight_attack
S -> fight_skill
R -> fight_run
V -> call stats
@end
@goto fight_round

# fight_attack
@set t.dmg = int(t.pow / 2) + rand(0, int(t.pow / 2))
@if chance(6)
@set t.dmg = t.dmg * 2
@fx shake
  |14>>> POWER MOVE! <<<
@end
@set t.loot = 1
@goto fight_hit

# fight_skill
@if sk <= 0
  |08You are too drained to use your skill again today.
@goto fight_round
@end
@set sk -= 1
@set t.loot = 1
@if cls == 1
@set t.dmg = (int(t.pow / 2) + rand(0, int(t.pow / 2))) * 3
  |14You run a DICTIONARY ATTACK - every word in the book, all at once!
@elif cls == 2
@set t.dmg = t.pow + rand(0, int(t.pow / 2))
@set t.heal = min(mhp - hp, int(mhp * 0.3))
@set hp += t.heal
  |13You DECRYPT your foe's weak point and mend |10{num(t.heal)}|13 of your own hit points!
@else
@set t.dmg = (int(t.pow / 2) + rand(0, int(t.pow / 2))) * 2
@set t.loot = 2
  |11You slip in through a BACKDOOR and empty their pockets on the way!
@end
@fx flash:14
@goto fight_hit

# fight_hit
  |07You hit |15{t.ename}|07 for |10{num(t.dmg)}|07 damage!
@set t.ehp -= t.dmg
@if t.ehp <= 0
@goto fight_won
@end
@goto fight_enemy

# fight_enemy
@set t.edmg = int(t.eatk / 2) + rand(0, int(t.eatk / 2)) - t.block
@if t.ftype == 3 and chance(25)
@anim breath 110 1
@fx flash:4
@set t.edmg = t.edmg + int(t.eatk / 3)
  |12The Crimson Packet breathes a torrent of malformed frames!
@end
@if t.edmg <= 0
  |08{t.ename} attacks with {t.ewpn}, but it glances off your {lower(t.aname)}.
@goto fight_round
@end
@set hp -= t.edmg
  |15{t.ename}|07 hits you with |15{t.ewpn}|07 for |12{num(t.edmg)}|07 damage!
@if hp <= 0
@set hp = 0
@goto fight_lost
@end
@goto fight_round

# fight_run
@if t.ftype == 3
  |12There is no running from the Crimson Packet. The tunnel has collapsed.
@goto fight_enemy
@end
@if t.ftype == 2
  |07You bow out of the ring. Your master snorts. "Come back when you mean it."
@pause
@goto town
@end
@if chance(65)
  |07You drop a smoke-test grenade and leg it. Coward. (A live coward.)
@pause
@goto iif_return
@end
  |12You try to flee, but {t.ename} cuts you off!
@goto fight_enemy

# iif_return
@if t.ftype == 4
@goto town
@end
@goto forest

# fight_won
@if t.ftype == 1
@goto won_monster
@elif t.ftype == 2
@goto won_master
@elif t.ftype == 3
@goto won_dragon
@end
@goto won_player

# fight_lost
@fx flash:4
@if t.ftype == 2
@set hp = 1
@set master = 1

  |12{t.ename} knocks you flat.|07 "Not yet, {u.name}. Tomorrow, perhaps."
  |08(You may challenge your master once a day.)
@pause
@goto town
@end
@if t.ftype == 4
@set t.x = pset(t.eid, "gold", pget(t.eid, "gold") + gold)
@news "|12" + u.name + "|04 attacked |12" + t.ename + "|04 in their sleep - and LOST. Embarrassing."
@else
@news "|12" + u.name + "|04 was " + cell("deaths", rand(1, rows("deaths")), "how") + " by |12" + t.ename + "|04."
@end
@goto die

# die
@set alive = 0
@set t.lost = gold
@set gold = 0
@set exp = exp - int(exp / 10)
@cls
@art grave
  |12You have been killed by {t.ename}.

  |07You lose the |14{num(t.lost)}|07 gold you were carrying and a tenth of your experience.
  |07Gold in the bank is safe. You will be restored from backup tomorrow.
@pause
@exit

# won_monster
@set t.g = int(t.egold * t.loot * (90 + rand(0, 20)) / 100)
@set gold += t.g
@set exp += t.eexp
@set kills += 1

  |10You have killed {t.ename}!
  |07You find |14{num(t.g)}|07 gold and gain |15{num(t.eexp)}|07 experience.
@if chance(4)
@set gems += 1
  |13Something glitters in the wreckage - a Gigabit Gem!
@end
@if lvl < 12 and exp >= cell("masters", lvl, "need")
  |14You feel ready to face your master. Visit the training hall!
@end
@pause
@goto forest
