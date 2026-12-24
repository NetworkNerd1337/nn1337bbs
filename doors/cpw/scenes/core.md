<!-- The Core Exchange in node 1: everything a rig can be fitted with, and the bank. -->
# core
@if loc != 1
  |12The Core Exchange is in node 1.|08 (|15E|08 then |151|08 flies you there.)
@goto prompt
@end
@cls
@art core
@goto core_menu

# core_menu
@set t.mh = cell("rigs", rig, "maxh")
@set t.md = cell("rigs", rig, "maxd")
@set t.ms = cell("rigs", rig, "maxs")
@set t.hp = 200 + holds * 10

  |07Your |15{cell("rigs", rig, "name")}|07: |15{holds}|07/{t.mh} slots · |15{num(dmn)}|07/{num(t.md)} daemons · |15{num(shd)}|07/{num(t.ms)} shields
  |07Credits aboard |14{num(cr)}|07 · in the bank |14{num(bank)}

  |03(|11P|03)ayload slots  |07{num(t.hp)} cr each (the price climbs as you add them)
  |03(|11D|03)aemons        |0760 cr each
  |03(|11S|03)hields        |07120 cr a point
  |03(|11R|03)ig yard       |07trade up to a bigger frame
  |03(|11T|03)race scanner  |07{iif(scan == 1, "fitted", "8,000 cr - see what waits in the next node")}
  |03(|11B|03)ank           |07credits the raiders cannot reach
  |03(|11L|03)eave
  |03The Core Exchange - your command? |07\
@menu
P -> core_slots
D -> core_daemons
S -> core_shields
R -> core_rigs
T -> core_scan
B -> bank
L -> core_leave
ENTER -> core_leave
Q -> core_leave
@end
@goto core_menu

# core_leave
@cls
@goto node

# core_slots
@set t.max = 0
@set t.cost = 0
@while holds + t.max < t.mh and t.cost + 200 + 10 * (holds + t.max) <= cr
@set t.cost += 200 + 10 * (holds + t.max)
@set t.max += 1
@end
@if holds >= t.mh
  |12This frame cannot take another slot.|08 The rig yard sells bigger ones.
@goto core_menu
@elif t.max <= 0
  |12A slot costs {num(t.hp)} credits. You have {num(cr)}.
@goto core_menu
@end
  |03How many slots? |08(at about {num(t.hp)} each) [{t.max}]|14: |07\
@input t.s 4
@set t.amt = iif(len(t.s) == 0, t.max, min(t.mh - holds, int(t.s)))
@set t.cost = t.amt * 200 + 10 * (t.amt * holds + t.amt * (t.amt - 1) / 2)
@if t.amt <= 0
@goto core_menu
@elif t.cost > cr
  |12{t.amt} slots would cost {num(t.cost)} credits. You have {num(cr)}.
@goto core_menu
@end
@set cr -= t.cost
@set holds += t.amt
  |10Welded on {t.amt} slot(s) for {num(t.cost)} credits.
@goto core_menu

# core_daemons
@set t.max = min(t.md - dmn, cr // 60)
@if dmn >= t.md
  |12Your rig's barracks are full.
@goto core_menu
@elif t.max <= 0
  |12A daemon costs 60 credits. You have {num(cr)}.
@goto core_menu
@end
  |03Hire how many daemons? |08[{t.max}]|14: |07\
@input t.s 6
@set t.amt = iif(len(t.s) == 0, t.max, min(t.max, int(t.s)))
@if t.amt > 0
@set cr -= t.amt * 60
@set dmn += t.amt
  |10{num(t.amt)} daemons report for duty.
@end
@goto core_menu

# core_shields
@set t.max = min(t.ms - shd, cr // 120)
@if shd >= t.ms
  |12Your shield grid is at its limit.
@goto core_menu
@elif t.max <= 0
  |12A shield point costs 120 credits. You have {num(cr)}.
@goto core_menu
@end
  |03Buy how many shield points? |08[{t.max}]|14: |07\
@input t.s 6
@set t.amt = iif(len(t.s) == 0, t.max, min(t.max, int(t.s)))
@if t.amt > 0
@set cr -= t.amt * 120
@set shd += t.amt
  |10Shields charged to {num(shd)}.
@end
@goto core_menu

# core_scan
@if scan == 1
  |08You already have a scanner.
@elif cr < 8000
  |12The scanner costs 8,000 credits. You have {num(cr)}.
@else
@set cr -= 8000
@set scan = 1
  |10Scanner fitted. |15S|10 at any node shows what is in the nodes linked to it.
@end
@goto core_menu

# core_rigs
@cls
|14  The Rig Yard
---
|03  {pad("#", 4)}{pad("Frame", 18)}{lpad("Price", 11)}{lpad("Slots", 9)}{lpad("Daemons", 10)}{lpad("Shields", 9)}{lpad("Attack", 9)}
@set t.i = 1
@while t.i <= rows("rigs")
  |15{pad(str(t.i), 4)}{iif(t.i == rig, "|10", "|07")}{pad(cell("rigs", t.i, "name"), 18)}{lpad(num(cell("rigs", t.i, "cost")), 11)}{lpad(cell("rigs", t.i, "base") + "-" + cell("rigs", t.i, "maxh"), 9)}{lpad(num(cell("rigs", t.i, "maxd")), 10)}{lpad(num(cell("rigs", t.i, "maxs")), 9)}{lpad(cell("rigs", t.i, "odds") + "%", 9)}
@set t.i += 1
@end
---
@set t.trade = cell("rigs", rig, "cost") // 2
  |07Yours (in green) is worth |14{num(t.trade)}|07 in trade. Slots, daemons and shields move
  |07across, up to what the new frame can carry.
  |03Buy which frame? |08(ENTER to leave)|14: |07\
@input t.s 2
@set t.r = int(t.s)
@cls
@if t.r < 1 or t.r > rows("rigs") or t.r == rig
@goto core_menu
@end
@set t.cost = cell("rigs", t.r, "cost") - t.trade
@if t.cost > cr
  |12The {cell("rigs", t.r, "name")} costs {num(t.cost)} credits after trade-in. You have {num(cr)}.
@goto core_menu
@elif cb + cc + ck > max(cell("rigs", t.r, "base"), min(holds, cell("rigs", t.r, "maxh")))
  |12Your payload would not fit in that frame. Sell some of it first.
@goto core_menu
@end
@set cr -= t.cost
@set rig = t.r
@set holds = max(cell("rigs", rig, "base"), min(holds, cell("rigs", rig, "maxh")))
@set dmn = min(dmn, cell("rigs", rig, "maxd"))
@set shd = min(shd, cell("rigs", rig, "maxs"))
@fx flash:11
  |10The yard crew wave you into a new |15{cell("rigs", rig, "name")}|10.
@news "|11" + u.name + "|03 now flies a |15" + cell("rigs", rig, "name") + "|03."
@goto core_menu

# bank
  |07Aboard |14{num(cr)}|07 · banked |14{num(bank)}
  |03(|11D|03)eposit   (|11W|03)ithdraw   (|11L|03)eave |14: |07\
@menu
D -> bank_dep
W -> bank_wd
L -> core_menu
ENTER -> core_menu
@end
@goto bank

# bank_dep
  |03Deposit how much? |08[{num(cr)}]|14: |07\
@input t.s 12
@set t.amt = iif(len(t.s) == 0, cr, min(cr, int(t.s)))
@if t.amt <= 0
  |08Nothing is deposited.
@else
@set cr -= t.amt
@set bank += t.amt
  |10Deposited {num(t.amt)} credits.
@end
@goto bank

# bank_wd
  |03Withdraw how much? |08[{num(bank)}]|14: |07\
@input t.s 12
@set t.amt = iif(len(t.s) == 0, bank, min(bank, int(t.s)))
@if t.amt <= 0
  |08Nothing is withdrawn.
@else
@set bank -= t.amt
@set cr += t.amt
  |10Withdrew {num(t.amt)} credits.
@end
@goto bank
