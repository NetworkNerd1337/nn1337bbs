<!-- Exchanges. Stock is shared by every pilot; the price follows it. -->
# port
@if loc == 1
@goto core
@end
@if cell("nodes", loc, "port") != 1
  |12There is no exchange in this node.
@goto prompt
@end
@if turns <= 0
  |12You are out of turns for today.
@goto prompt
@end
@set turns -= 1
@set t.n = loc
@set t.pct = cell("nodes", loc, "pct")
@set t.cap = cell("nodes", loc, "cap")

  |14Docking at {cell("nodes", loc, "pname")}...
  |03{pad("Goods", 12)}{pad("They", 8)}{lpad("Price", 7)}{lpad("Have / want", 14)}{lpad("Aboard", 9)}
@set t.ci = 2
@while t.ci >= 0
@call com
  |15{pad(t.cname, 12)}{iif(t.mode == 1, "|10sell    ", "|11buy     ")}|07{lpad(num(t.price), 7)}{lpad(iif(t.mode == 1, "have ", "want ") + num(t.q), 14)}{lpad(num(t.have), 9)}
@set t.ci -= 1
@end
  |08Credits |14{num(cr)}|08 · free slots |15{holds - cb - cc - ck}|08 of {holds}
@set t.did = 0
@set t.ci = 2
@while t.ci >= 0
@call com
@if t.mode == 2 and t.have > 0 and t.q <= 0
  |08They have all the {t.cname} they want today.
@end
@if t.mode == 2 and t.have > 0 and t.q > 0
@set t.max = min(t.have, t.q)
  |11Sell how many {t.cname} at {num(t.price)}? |08[{t.max}]|14: |07\
@input t.s 6
@set t.amt = iif(len(t.s) == 0, t.max, min(t.max, int(t.s)))
@if t.amt > 0
@set t.d = 0 - t.amt
@call cargo_add
@set cr += t.amt * t.price
@set t.q -= t.amt
@call stk_set
@set t.did = 1
  |10Sold {num(t.amt)} {t.cname} for {num(t.amt * t.price)} credits.
@end
@end
@set t.ci -= 1
@end
@set t.ci = 2
@while t.ci >= 0
@call com
@set t.max = min(holds - cb - cc - ck, t.q, cr // t.price)
@if t.mode == 1 and t.max > 0
  |10Buy how many {t.cname} at {num(t.price)}? |08[{t.max}]|14: |07\
@input t.s 6
@set t.amt = iif(len(t.s) == 0, t.max, min(t.max, int(t.s)))
@if t.amt > 0
@set t.d = t.amt
@call cargo_add
@set cr -= t.amt * t.price
@set t.q -= t.amt
@call stk_set
@set t.did = 1
  |10Bought {num(t.amt)} {t.cname} for {num(t.amt * t.price)} credits.
@end
@end
@set t.ci -= 1
@end
@if t.did == 0
  |08Nothing changes hands. The dock fee was a turn all the same.
@end
  |08You undock with |14{num(cr)}|08 credits and |15{cb + cc + ck}|08 of {holds} slots full.
@goto prompt

<!-- Everything about good t.ci at this exchange: name, mode (1 they sell, 2 they buy), stock, price, what you carry. -->
# com
@if t.ci == 0
@set t.cname = "Bandwidth"
@set t.base = 20
@set t.have = cb
@set t.mode = cell("nodes", loc, "b")
@elif t.ci == 1
@set t.cname = "Cycles"
@set t.base = 45
@set t.have = cc
@set t.mode = cell("nodes", loc, "c")
@else
@set t.cname = "Keys"
@set t.base = 90
@set t.have = ck
@set t.mode = cell("nodes", loc, "k")
@end
@call stk_get
@if t.mode == 1
@set t.price = max(1, int(t.base * t.pct * (130 - 60 * t.q / t.cap) / 10000))
@else
@set t.price = max(1, int(t.base * t.pct * (80 + 60 * t.q / t.cap) / 10000))
@end
@return

# cargo_add
@if t.ci == 0
@set cb += t.d
@elif t.ci == 1
@set cc += t.d
@else
@set ck += t.d
@end
@return
