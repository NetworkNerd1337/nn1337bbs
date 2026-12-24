<!-- Shops, healer and bank. The two shops share the "shop" scenes; t.shop / t.col say which table. -->
# weapons
@set t.shop = "weapons"
@set t.col = "atk"
@set t.title = "Karl's Kernel Weaponry"
@set t.blurb = "Karl wipes thermal paste off his hands. \"Everything here voids a warranty.\""
@goto shop

# armour
@set t.shop = "armour"
@set t.col = "def"
@set t.title = "Annie's Firewall Armour"
@set t.blurb = "Annie doesn't look up from her rule table. \"Default deny. What do you want?\""
@goto shop

# shop
@cls
|14  {t.title}
---
  |07{t.blurb}

  |02(|10B|02)uy   (|10S|02)ell what you carry   (|10R|02)eturn to town      |08Gold: |14{num(gold)}
  |02{t.title} - your command? |07\
@menu
B -> shop_list
S -> shop_sell
R -> town
ENTER -> town
@end
@goto shop

# shop_list
@cls
|14  {t.title}
---
@set t.have = iif(t.shop == "weapons", wpn, arm)
|03   #  {pad("Item", 26)}{lpad("Price", 14)}{lpad(iif(t.col == "atk", "Attack", "Defence"), 10)}
@set t.i = 1
@while t.i <= rows(t.shop)
  |15{lpad(str(t.i), 2)}{iif(t.i == t.have, "|10* ", "  ")}|11{pad(cell(t.shop, t.i, "name"), 26)}|14{lpad(num(cell(t.shop, t.i, "price")), 14)}|07{lpad("+" + cell(t.shop, t.i, t.col), 10)}
@set t.i += 1
@end

  |08You have |14{num(gold)}|08 gold. |10*|08 marks what you carry; it is traded in at half price.
  |02Buy which number? (ENTER = none) |07\
@inputnum t.n 2
@if t.n < 1 or t.n > rows(t.shop)
@goto shop
@end
@set t.have = iif(t.shop == "weapons", wpn, arm)
@set t.trade = iif(t.have > 0, int(cell(t.shop, t.have, "price") / 2), 0)
@set t.cost = cell(t.shop, t.n, "price") - t.trade
@if t.n == t.have
  |08You already own one of those.
@elif t.cost > gold
  |12You are {num(t.cost - gold)} gold short, even with the trade-in. Window shopping is free.
@else
@set gold -= t.cost
@if t.shop == "weapons"
@set wpn = t.n
@else
@set arm = t.n
@end
  |10Sold! You are now equipped with |15{cell(t.shop, t.n, "name")}|10.
@end
@pause
@goto shop

# shop_sell
@set t.have = iif(t.shop == "weapons", wpn, arm)
@if t.have == 0
  |08You have nothing to sell here.
@pause
@goto shop
@end
@set t.trade = int(cell(t.shop, t.have, "price") / 2)
  |07"For your {cell(t.shop, t.have, "name")}? I'll give you |14{num(t.trade)}|07 gold."
  |02Sell it? (|10Y|02/|10N|02) |07\
@key t.k "YN"
@if t.k == "Y"
@set gold += t.trade
@if t.shop == "weapons"
@set wpn = 0
@else
@set arm = 0
@end
  |10Done.
@pause
@end
@goto shop

# healer
@cls
|10  The Patch Clinic
---
@set t.rate = lvl * lvl
@set t.hurt = mhp - hp
  |07A nurse in an anti-static smock looks you over. "We charge |14{t.rate}|07 gold
  |07per hit point at your level. No refunds, no rollbacks."

@if t.hurt <= 0
  |10"You're fully patched. Go get hurt and come back."
@pause
@goto healer_out
@end
  |07You are down |12{num(t.hurt)}|07 hit points. A full patch costs |14{num(t.hurt * t.rate)}|07 gold.
  |08You have |14{num(gold)}|08 gold.

  |02(|10H|02)eal all you can afford   (|10R|02)eturn
  |02The Patch Clinic - your command? |07\
@menu
H -> healer_do
R -> healer_out
ENTER -> healer_out
@end
@goto healer

# healer_do
@set t.n = min(t.hurt, gold // t.rate)
@if t.n <= 0
  |12"No gold, no patch. Try the forest floor - sometimes it's free."
@else
@set gold -= t.n * t.rate
@set hp += t.n
  |10{num(t.n)} hit points restored for |14{num(t.n * t.rate)}|10 gold.
@end
@pause
@goto healer_out

# healer_out
@if t.infor == 1
@goto forest
@end
@goto town

# bank
@cls
|14  Ye Olde Bit Bank
---
  |07A teller behind bullet-proof plexiglass counts in binary under her breath.
  |07"Gold in here is safe from death and thieves. Two percent a day."

  |02Gold on hand: |14{num(gold)}     |02In the bank: |14{num(bank)}

  |02(|10D|02)eposit   (|10W|02)ithdraw   (|10R|02)eturn to town
  |02Ye Olde Bit Bank - your command? |07\
@menu
D -> bank_dep
W -> bank_wd
R -> town
ENTER -> town
@end
@goto bank

# bank_dep
  |02Deposit how much? (ENTER = everything) |07\
@input t.s 12
@set t.n = iif(len(t.s) == 0, gold, min(gold, int(t.s)))
@if t.n <= 0
  |08"That is not an amount," says the teller. Nothing is deposited.
@else
@set gold -= t.n
@set bank += t.n
  |10Deposited {num(t.n)} gold.
@end
@pause
@goto bank

# bank_wd
  |02Withdraw how much? (ENTER = everything) |07\
@input t.s 12
@set t.n = iif(len(t.s) == 0, bank, min(bank, int(t.s)))
@if t.n <= 0
  |08"That is not an amount," says the teller. Nothing is withdrawn.
@else
@set bank -= t.n
@set gold += t.n
  |10Withdrew {num(t.n)} gold.
@end
@pause
@goto bank
