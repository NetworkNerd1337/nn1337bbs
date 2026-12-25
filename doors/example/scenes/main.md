<!-- The entry scene is "start" (see "entry:" in door.md). -->
# start
@cls
@art title
@if has("games") == 0
@set games = 0
@set wins = 0
@set best = 0
|10 First time here, {u.name}? Pete will go easy on you. (He won't.)
@end
@goto lobby

# lobby

|11 Port Scanner Pete has locked himself out of his own firewall again.
|03 One port between 1 and 100 is still open. Find it in as few probes as you can.

|07 Games: |15{games}|07   Wins: |15{wins}|07   Best: |15{iif(best > 0, str(best) + " probes", "none yet")}
|07 Board record: |14{iif(g.record > 0, str(g.record) + " probes by " + g.holder, "nobody yet")}

   |08[|14P|08] |11Probe some ports     |08[|14H|08] |11Hall of fame
   |08[|14N|08] |11News                 |08[|14Q|08] |11Quit to the BBS

|15 Your command|14: |07\
@menu
P -> play
H -> call hall
N -> call news
Q -> bye
@end
@goto lobby

# play
@set t.port = rand(1, 100)
@set t.tries = 0
@set games += 1
@cls
@anim scan 90 2
|10 Pete: "Okay. I *think* I left one open..."
@while 1
|11 Probe which port |03(1-100, 0 gives up)|14: |07\
@inputnum t.guess
@if t.guess == 0
|12 Pete sighs. It was port {t.port}.
@pause
@goto lobby
@end
@set t.tries += 1
@if t.guess == t.port
@goto won
@elif t.guess < t.port
|14   Filtered. |07Try a |15higher|07 port.
@else
|14   Filtered. |07Try a |15lower|07 port.
@end
@end

# won
@fx flash:10
@set wins += 1
|10   OPEN!  |07You found port |15{t.port}|07 in |15{t.tries}|07 probe(s). Rank: |14{cell("ranks", clamp(t.tries, 1, rows("ranks")), "title")}
@if best == 0 or t.tries < best
@set best = t.tries
@end
@if g.record == 0 or t.tries < g.record
@set g.record = t.tries
@set g.holder = u.name
@news "|14" + u.name + "|07 set a new record: port found in |15" + t.tries + "|07 probes!"
|13   That is a new board record!
@end
@pause
@goto lobby

# hall
@cls
|14  Hall of Fame |08- most wins
---
@set t.i = 1
@while t.i <= 10 and pget(ptop("wins", t.i), "wins") > 0
@set t.id = ptop("wins", t.i)
  |15{lpad(str(t.i), 2)}. |11{pad(pname(t.id), 24)}|07{lpad(str(pget(t.id, "wins")), 5)} wins
@set t.i += 1
@end
@if t.i == 1
  |08Nobody has beaten Pete yet.
@end
@pause

# news
@cls
|14  Pete's Port Gazette
---
@shownews 12
@pause

# bye
|03 Pete waves a patch cable at you. "Come back when you've learned to count!"
@exit
