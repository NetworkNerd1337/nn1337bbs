<!-- Crimson Packet Wars: start-up, the shared world, new pilots, the node display and the command prompt. -->
# start
@art title
@if g.init != 1
@call world_init
@end
@if g.day != sys.day
@call world_day
@end
@set t.np = 0
@while t.np < 200 and pget(ptop("worth", t.np + 1), "init") == 1
@set t.np += 1
@end

@if g.purged > 0
|08      {t.np} pilot(s) on the Net · |04the Hive has been broken |12{g.purged}|04x · last by |12{g.hero}
@else
|08      A door game for |07{sys.bbs}|08 · {t.np} pilot(s) on the Net · |04the Hive stands
@end
      |03(|11E|03)nter the Net   (|11I|03)nstructions   (|11R|03)ankings   (|11Q|03)uit
      |03Your choice, pilot? |07\
@menu
E -> enter
ENTER -> enter
I -> call help
R -> call rankings
Q -> exit
@end
@goto start

<!-- Build the shared strings: every exchange starts full, no node is held. -->
# world_init
@set t.s = ""
@set t.d = ""
@set t.i = 1
@while t.i <= rows("nodes")
@set t.c4 = substr(str(10000 + cell("nodes", t.i, "cap")), 1, 4)
@set t.s = t.s + t.c4 + t.c4 + t.c4
@set t.d = t.d + "00000000000"
@if cell("nodes", t.i, "name") == "The Hive"
@set g.hnode = t.i
@end
@set t.i += 1
@end
@set g.stk = t.s
@set g.dep = t.d
@set g.hmax = 4000
@set g.hive = 4000
@set g.day = sys.day
@set g.init = 1
@news "|08-=- |07The Net comes up. Exchanges open their books. Something stirs in node " + g.hnode + "."
@return

<!-- Once a day: every exchange recovers a fifth of its stock, and the Hive regrows. -->
# world_day
@set t.s = ""
@set t.i = 1
@while t.i <= rows("nodes")
@set t.cap = cell("nodes", t.i, "cap")
@set t.off = (t.i - 1) * 12
@set t.s = t.s + substr(str(10000 + min(t.cap, int(substr(g.stk, t.off, 4)) + t.cap // 5)), 1, 4)
@set t.s = t.s + substr(str(10000 + min(t.cap, int(substr(g.stk, t.off + 4, 4)) + t.cap // 5)), 1, 4)
@set t.s = t.s + substr(str(10000 + min(t.cap, int(substr(g.stk, t.off + 8, 4)) + t.cap // 5)), 1, 4)
@set t.i += 1
@end
@set g.stk = t.s
@set g.hive = min(g.hmax, g.hive + g.hmax // 10)
@set g.day = sys.day
@news "|08-=- |07A new day on the Net. Exchanges restock. |08-=-"
@return

# enter
@if init != 1
@goto newpilot
@end
@cls
@goto node

# newpilot
@cls
|12  Welcome to the Net, {u.name}.
---
|07  Somebody sold you a |15Scout Frame|07 - twenty payload slots, fifty tired
|07  daemons and an autopilot that mostly works - and 2,000 credits of
|07  somebody else's money. The rest is up to you.

|07  Buy cheap at one exchange, sell dear at another. Spend the difference on
|07  slots, daemons and shields at |11the Core|07 (node 1). The |10Backbone|07 around
|07  the Core is patrolled; the |14Open Net|07 beyond it is not; and in the
|12  Darknet|07 nobody will even hear your rig come apart.

|07  Type |15?|07 at any node for the commands.
@set init = 1
@set loc = 1
@set prev = 1
@set cr = 2000
@set bank = 0
@set rig = 1
@set holds = 20
@set dmn = 50
@set shd = 0
@set turns = 150
@set day = sys.day
@set worth = 9000
@set seen = "1" + repeat("0", 80) + repeat("0", 18)
@news "|11" + u.name + "|03 jacked in with a second-hand Scout Frame."
@pause
@cls
@goto node

<!-- Things that must be true every time the pilot is at a prompt. -->
# upkeep
@if g.day != sys.day
@call world_day
@end
@if day != sys.day
@set day = sys.day
@set turns = 150
  |10A new day: your rig has 150 turns.
@end
@if pod == 1
@set pod = 0

|12  While you were jacked out, |15{podby}|12 tore your rig open. Your payload,
|12  daemons and shields are gone, and a tenth of your credits with them.
|12  A patrol towed what was left back to the Core.
@end
@set last = sys.time
@set worth = cr + bank + cell("rigs", rig, "cost") + holds * 200 + dmn * 60 + shd * 120 + cb * 20 + cc * 45 + ck * 90
@return

# node
@call upkeep
@call show_node
@goto prompt

# show_node
@set t.zone = cell("nodes", loc, "zone")
@set t.n = loc
@call dep_get

  |03Node     |08: |15{loc} |07{cell("nodes", loc, "name")} |08({iif(t.zone == 0, "|10Backbone", iif(t.zone == 1, "|14Open Net", "|12Darknet"))}|08)
@if loc == 1
  |03Exchange |08: |11The Core Exchange |08- rigs, slots, daemons, shields, bank (|15X|08)
@elif loc == g.hnode
  |03Hive     |08: |12{num(g.hive)} daemons |08of {num(g.hmax)} (|15A|08 to attack)
@elif cell("nodes", loc, "port") == 1
@set t.sl = iif(cell("nodes", loc, "b") == 1, "Bandwidth ", "") + iif(cell("nodes", loc, "c") == 1, "Cycles ", "") + iif(cell("nodes", loc, "k") == 1, "Keys ", "")
@set t.by = iif(cell("nodes", loc, "b") == 2, "Bandwidth ", "") + iif(cell("nodes", loc, "c") == 2, "Cycles ", "") + iif(cell("nodes", loc, "k") == 2, "Keys ", "")
  |03Exchange |08: |14{cell("nodes", loc, "pname")} |08(|15P|08)
  |03         |08  sells |10{t.sl}|08· buys |11{t.by}
@end
@if t.cnt > 0
  |03Daemons  |08: |12{num(t.cnt)} |08on guard for |07{iif(t.own == u.id, "you", pname(t.own))}
@end
@set t.i = 1
@set t.more = 0
@set t.rigs = ""
@while t.i <= 40 and ptop("worth", t.i) > 0
@set t.id = ptop("worth", t.i)
@if t.id != u.id and pget(t.id, "init") == 1 and pget(t.id, "loc") == loc
@if len(t.rigs) + len(pname(t.id)) > 50
@set t.more += 1
@else
@set t.rigs = t.rigs + iif(len(t.rigs) > 0, "|08, ", "") + "|07" + pname(t.id)
@end
@end
@set t.i += 1
@end
@if len(t.rigs) > 0
  |03Rigs     |08: {t.rigs}{iif(t.more > 0, " |08and " + t.more + " more", "")}
@end
@call links
  |03Links    |08: {t.ls}
@return

<!-- t.ls = the linked nodes; ones you have not visited are in brackets. -->
# links
@set t.ls = ""
@set t.i = 1
@while t.i <= 6
@set t.l = cell("nodes", loc, "l" + t.i)
@if t.l > 0
@set t.ls = t.ls + iif(len(t.ls) > 0, " |08- ", "") + iif(substr(seen, t.l - 1, 1) == "1", "|11" + t.l, "|03(" + t.l + ")")
@end
@set t.i += 1
@end
@return

# prompt
  |03Command |08[|11{turns}|08 turns · |14{num(cr)}|08 cr] (|15?|08=help)|14: |07\
@input t.cmd 6
@call upkeep
@set t.cmd = upper(t.cmd)
@set t.to = int(t.cmd)
@if t.to > 0
@goto move
@end
@if t.cmd == ""
@goto node
@elif t.cmd == "P" or t.cmd == "T"
@goto port
@elif t.cmd == "E"
@goto express
@elif t.cmd == "S"
@goto scan
@elif t.cmd == "C"
@goto computer
@elif t.cmd == "D"
@goto deploy
@elif t.cmd == "A"
@goto attack
@elif t.cmd == "X"
@goto core
@elif t.cmd == "I" or t.cmd == "V"
@call sheet
@goto node
@elif t.cmd == "R"
@call rankings
@goto node
@elif t.cmd == "N"
@call news
@goto node
@elif t.cmd == "?" or t.cmd == "H"
@call commands
@goto prompt
@elif t.cmd == "Q"
@goto quit
@end
  |08Unknown command. Type |15?|08 for the list, or a node number to move.
@goto prompt

# commands

  |15<number>|07 move to a linked node (1 turn)  |15E|07 express: autopilot to any node
  |15P|07 dock and trade here (1 turn)           |15S|07 scan the linked nodes
  |15D|07 deploy or recall daemons here          |15A|07 attack a rig here, or the Hive
  |15C|07 computer: exchanges seen, routes       |15X|07 the Core Exchange (node 1)
  |15I|07 pilot sheet   |15R|07 rankings   |15N|07 news   |15Q|07 jack out   |15ENTER|07 look again
@return

# help
@cls
|12  Crimson Packet Wars
---
|07  The Net is 99 nodes joined by links. You fly a rig from node to node;
|07  every hop costs a |15turn|07 and you get 150 turns a day (days roll over at
|07  00:00 UTC). Everyone on this board shares the same Net.

|10  Trading
|07  * About half the nodes have an |15exchange|07. Each one |10sells|07 some of the
|07    three goods - |15Bandwidth|07, |15Cycles|07, |15Keys|07 - and |11buys|07 the others.
|07  * Stock is shared by all pilots. A full exchange sells cheap; a hungry
|07    one pays well. Drain it and the price turns against you. Exchanges
|07    recover a fifth of their stock each day.
|07  * Docking costs a turn. ENTER at a quantity prompt means "as many as
|07    possible".

|14  Your rig
|07  * |15Payload slots|07 carry goods. |15Daemons|07 fight for you. |15Shields|07 soak up
|07    the hits your daemons cannot. Buy all three, and bigger rigs, at the
|07    Core Exchange in node 1. The bank there keeps credits out of reach.
@pause
@cls
|12  Trouble
---
|07  * The |10Backbone|07 (the Core and the nodes beside it) is patrolled: no
|07    rogues, no blockades, no raids. Park there before you jack out.
|07  * In the |14Open Net|07 and the |12Darknet|07 rogue programs jump rigs. Fight,
|07    flee or pay them off. Killing them pays a bounty.
|07  * |15Deployed daemons.|07 Leave daemons in a node and nobody passes without
|07    beating them. Run into somebody else's and you must fight or go back.
|07  * |15Raids.|07 A rig left outside the Backbone can be attacked while its
|07    pilot is away. The winner takes its payload and a tenth of the
|07    credits aboard; the loser wakes up at the Core in a bare rig.
|07  * |12The Hive|07 sits at the far end of the Darknet behind thousands of
|07    daemons. Every pilot's attacks wear it down; whoever lands the last
|07    blow takes the bounty and the glory. Then it grows back, bigger.

|07  * |15Getting around.|07 Nodes in (brackets) are ones you have not visited.
|07    |15E|07 flies the shortest path to any node, a turn per hop, and stops if
|07    something gets in the way. A scanner (Core Exchange) shows what is
|07    waiting next door.
@pause
@return

# quit
@if cell("nodes", loc, "zone") == 0
  |10Your rig is docked in the Backbone. The patrols will mind it.
@else
  |12Your rig will drift here, outside the Backbone, where others can raid it.
@end
  |03Jack out? (Y/N) |07\
@menu
Y -> quit_yes
N -> node
ENTER -> node
@end
@goto node

# quit_yes
  |08Connection closed by foreign host.
@exit

<!-- One stock field: t.n = node, t.ci = 0 Bandwidth, 1 Cycles, 2 Keys. -->
# stk_get
@set t.q = int(substr(g.stk, (t.n - 1) * 12 + t.ci * 4, 4))
@return

# stk_set
@set t.off = (t.n - 1) * 12 + t.ci * 4
@set g.stk = substr(g.stk, 0, t.off) + substr(str(10000 + clamp(t.q, 0, 9999)), 1, 4) + substr(g.stk, t.off + 4, 1300)
@return

<!-- Daemons deployed in node t.n: t.own = owner's id, t.cnt = how many. -->
# dep_get
@set t.own = int(substr(g.dep, (t.n - 1) * 11, 5))
@set t.cnt = int(substr(g.dep, (t.n - 1) * 11 + 5, 6))
@return

# dep_set
@if t.cnt <= 0
@set t.cnt = 0
@set t.own = 0
@end
@set t.off = (t.n - 1) * 11
@set g.dep = substr(g.dep, 0, t.off) + substr(str(100000 + t.own), 1, 5) + substr(str(1000000 + clamp(t.cnt, 0, 999999)), 1, 6) + substr(g.dep, t.off + 11, 1300)
@return
