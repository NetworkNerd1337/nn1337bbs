<!-- Moving about: single hops, the autopilot, arrival, scanning and the computer. -->
# move
@set t.dest = 0
@if t.to == loc
  |08You are already in node {loc}.
@goto prompt
@end
@set t.ok = 0
@set t.i = 1
@while t.i <= 6
@if cell("nodes", loc, "l" + t.i) == t.to
@set t.ok = 1
@end
@set t.i += 1
@end
@if t.ok == 0
@call links
  |12No link from here to node {t.to}.|08 Links: {t.ls}|08 · |15E|08 flies longer routes.
@goto prompt
@end
@goto hop

<!-- One hop to the linked node t.to. -->
# hop
@if turns <= 0 and t.dest > 0
@set t.dest = 0
  |12Out of turns: the autopilot drops you here.|08 They come back at 00:00 UTC.
@goto node
@elif turns <= 0
  |12You are out of turns for today.|08 They come back at 00:00 UTC.
@goto prompt
@end
@set turns -= 1
@set prev = loc
@set loc = t.to
@set seen = substr(seen, 0, loc - 1) + "1" + substr(seen, loc, 100)
@anim hop 45 1
@goto arrive

# arrive
@set t.n = loc
@call dep_get
@if t.cnt > 0 and t.own != u.id
@set t.dest = 0
@set t.inside = 0
@goto blockade
@end
@set t.zone = cell("nodes", loc, "zone")
@if t.zone > 0 and loc != g.hnode and chance(t.zone * 7)
@set t.dest = 0
@goto rogue
@end
@if t.zone > 0 and chance(5)
@call find
@end
@if t.dest > 0 and loc != t.dest
  |08  ...through node |07{loc}|08 {cell("nodes", loc, "name")}
@set t.to = cell("route", loc, "t" + t.dest)
@goto hop
@end
@set t.dest = 0
@goto node

# find
@set t.f = rand(1, 3)
@if t.f == 1
@set t.amt = rand(100, 500) * t.zone
@set cr += t.amt
  |10A dead rig tumbles past. Its wallet still has |15{num(t.amt)}|10 credits in it.
@elif t.f == 2 and dmn < cell("rigs", rig, "maxd")
@set t.amt = min(cell("rigs", rig, "maxd") - dmn, rand(5, 20) * t.zone)
@set dmn += t.amt
  |10{t.amt} orphaned daemons latch on to your rig and ask no questions.
@else
  |08A burst of line noise. For a moment every address looks like yours.
@end
@return

# express
  |03Express to which node? |08(1-{rows("nodes")}, ENTER to cancel)|14: |07\
@input t.s 4
@set t.dest = int(t.s)
@if t.dest < 1 or t.dest > rows("nodes") or t.dest == loc
@set t.dest = 0
@goto prompt
@end
@set t.a = loc
@set t.b = t.dest
@call hops
@if t.h > turns
  |12Node {t.dest} is {t.h} hops away and you have {turns} turns.|08 Going as far as they last.
@else
  |08Node {t.dest} is {t.h} hop(s) away. Engaging autopilot.
@end
@set t.to = cell("route", loc, "t" + t.dest)
@goto hop

<!-- t.h = hops from node t.a to node t.b along the autopilot's path. -->
# hops
@set t.h = 0
@while t.a != t.b and t.h < 60
@set t.a = cell("route", t.a, "t" + t.b)
@set t.h += 1
@end
@return

# scan
@if scan != 1
  |12You have no scanner.|08 The Core Exchange sells one.
@goto prompt
@end
@set t.rc = "000000"
@set t.j = 1
@while t.j <= 60 and pget(ptop("worth", t.j), "init") == 1
@set t.id = ptop("worth", t.j)
@set t.pl = pget(t.id, "loc")
@set t.i = 1
@while t.i <= 6 and t.id != u.id
@if cell("nodes", loc, "l" + t.i) == t.pl
@set t.rc = substr(t.rc, 0, t.i - 1) + min(9, int(substr(t.rc, t.i - 1, 1)) + 1) + substr(t.rc, t.i, 6)
@end
@set t.i += 1
@end
@set t.j += 1
@end

  |03{pad("Node", 5)}{pad("Name", 22)}{pad("Zone", 10)}{pad("Exchange", 27)}{pad("Rigs", 5)}Daemons
@set t.i = 1
@while t.i <= 6
@set t.l = cell("nodes", loc, "l" + t.i)
@if t.l > 0
@set t.n = t.l
@call dep_get
@set t.z = cell("nodes", t.l, "zone")
@set t.rn = int(substr(t.rc, t.i - 1, 1))
  |15{pad(str(t.l), 5)}|07{pad(cell("nodes", t.l, "name"), 22)}{iif(t.z == 0, "|10Backbone  ", iif(t.z == 1, "|14Open Net  ", "|12Darknet   "))}|07{pad(iif(t.l == 1, "The Core Exchange", iif(t.l == g.hnode, "THE HIVE", iif(cell("nodes", t.l, "port") == 1, cell("nodes", t.l, "pname"), "-"))), 27)}{pad(iif(t.rn == 0, "|08-", iif(t.rn == 9, "|159+", "|15" + t.rn)), 5)}{iif(t.cnt > 0 and t.own != u.id, "|12" + num(t.cnt), iif(t.cnt > 0, "|10" + num(t.cnt) + " (yours)", "|08-"))}
@end
@set t.i += 1
@end
@goto prompt

# computer
  |03Computer: |08(|15E|08)xchanges you have seen   (|15R|08)oute to a node   (|15Q|08)uit |14: |07\
@menu
E -> comp_ports
R -> comp_route
Q -> prompt
ENTER -> prompt
@end
@goto prompt

# comp_ports
@cls
|14  Exchanges you have visited
---
|03  {pad("Node", 6)}{pad("Exchange", 28)}{pad("Bandwidth", 11)}{pad("Cycles", 9)}{pad("Keys", 8)}{pad("Zone", 10)}Hops
@set t.i = 1
@set t.shown = 0
@while t.i <= rows("nodes")
@if cell("nodes", t.i, "port") == 1 and substr(seen, t.i - 1, 1) == "1"
@set t.a = loc
@set t.b = t.i
@call hops
@set t.z = cell("nodes", t.i, "zone")
  |15{pad(str(t.i), 6)}|07{pad(cell("nodes", t.i, "pname"), 28)}{iif(cell("nodes", t.i, "b") == 1, "|10sells      ", "|11buys       ")}{iif(cell("nodes", t.i, "c") == 1, "|10sells    ", "|11buys     ")}{iif(cell("nodes", t.i, "k") == 1, "|10sells   ", "|11buys    ")}{iif(t.z == 0, "|10Backbone  ", iif(t.z == 1, "|14Open Net  ", "|12Darknet   "))}|07{t.h}
@set t.shown += 1
@if t.shown % 19 == 0
@pause
@end
@end
@set t.i += 1
@end
@if t.shown == 0
  |08None yet. Try the nodes linked to the Core.
@end
---
@pause
@cls
@goto node

# comp_route
  |03Route to which node? |08(1-{rows("nodes")})|14: |07\
@input t.s 4
@set t.b = int(t.s)
@if t.b < 1 or t.b > rows("nodes") or t.b == loc
@goto prompt
@end
@set t.a = loc
@set t.rt = "|11" + loc
@set t.h = 0
@while t.a != t.b and t.h < 60
@set t.a = cell("route", t.a, "t" + t.b)
@set t.rt = t.rt + " |08> " + iif(substr(seen, t.a - 1, 1) == "1", "|11" + t.a, "|03(" + t.a + ")")
@set t.h += 1
@if t.h % 12 == 0
  {t.rt}
@set t.rt = "   "
@end
@end
  {t.rt}
  |08{t.h} hop(s). {cell("nodes", t.b, "name")}, {iif(cell("nodes", t.b, "zone") == 0, "Backbone", iif(cell("nodes", t.b, "zone") == 1, "Open Net", "Darknet"))}.
@goto prompt
