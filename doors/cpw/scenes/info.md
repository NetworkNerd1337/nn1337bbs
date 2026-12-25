<!-- Pilot sheet, rankings, news. -->
# sheet
@call upkeep
@set t.i = 1
@set t.rank = 1
@while t.i <= rows("ranks")
@if worth >= cell("ranks", t.i, "worth")
@set t.rank = t.i
@end
@set t.i += 1
@end
@cls
|14  {u.name} |08- |07{cell("ranks", t.rank, "name")}
---
  |03{pad("Rig", 16)}|08: |15{cell("rigs", rig, "name")}
  |03{pad("Payload slots", 16)}|08: |07{holds} of {cell("rigs", rig, "maxh")}    |08(|07Bandwidth {cb} · Cycles {cc} · Keys {ck}|08)
  |03{pad("Daemons", 16)}|08: |07{pad(num(dmn) + " of " + num(cell("rigs", rig, "maxd")), 22)}|03{pad("Shields", 10)}|08: |07{num(shd)} of {num(cell("rigs", rig, "maxs"))}
  |03{pad("Credits aboard", 16)}|08: |14{pad(num(cr), 22)}|03{pad("Banked", 10)}|08: |14{num(bank)}
  |03{pad("Net worth", 16)}|08: |14{pad(num(worth), 22)}|03{pad("Scanner", 10)}|08: |07{iif(scan == 1, "fitted", "none")}
  |03{pad("Turns left", 16)}|08: |07{pad(str(turns), 22)}|03{pad("Node", 10)}|08: |07{loc} {cell("nodes", loc, "name")}
  |03{pad("Fights won", 16)}|08: |07{pad(str(kills), 22)}|03{pad("Hive kills", 10)}|08: |12{purges}
---
@pause
@cls
@return

# rankings
@cls
|14  Pilots of the Net
---
|03  {pad("#", 4)}{pad("Pilot", 22)}{pad("Rig", 18)}{lpad("Net worth", 14)}{lpad("Fights", 8)}  Hive
@set t.i = 1
@set t.shown = 0
@while t.i <= 15 and ptop("worth", t.i) > 0
@set t.id = ptop("worth", t.i)
@if pget(t.id, "init") == 1
@set t.shown += 1
  |15{pad(str(t.i), 4)}|11{pad(pname(t.id), 22)}|07{pad(cell("rigs", pget(t.id, "rig"), "name"), 18)}|14{lpad(num(pget(t.id, "worth")), 14)}|07{lpad(str(pget(t.id, "kills")), 8)}  |12{pget(t.id, "purges")}
@end
@set t.i += 1
@end
@if t.shown == 0
  |08No pilot has entered the Net yet. Be the first: |11E|08 on the title screen.
@end
---
@pause
@cls
@return

# news
@cls
|14  The Net Wire |08- what the exchanges are saying
---
@shownews 18
---
@pause
@cls
@return
