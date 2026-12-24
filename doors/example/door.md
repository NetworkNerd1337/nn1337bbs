---
name: Port Scanner Pete (Example Door)
id: example
version: 1.0
author: NN1337 BBS
description: A tiny guessing game. Read its source to learn DoorScript.
entry: start
---

# How to write a door for NN1337 BBS

A door is a **.zip of plain text files**. There is no compiled code and no
access to the server: the BBS reads your Markdown, checks it, and runs it in
its own little interpreter.

    door.md            this file: the header block above + your notes
    scenes/*.md        your program. Each "# name" heading starts a scene.
    data/*.md          optional tables: "# name" heading + a Markdown table
    art/*.ans / .txt   optional screens (pipe colour codes or real ANSI)
    art/*.anim         optional animations: frames separated by
                       "@frame [ms]" lines

Zip the *contents* (door.md at the top level), then use **U** on the door
menu. The validator tells you the file and line of anything it does not
like.

## Text

Any line in a scene that does not start with `@` is printed.

    |14Hello, |15{u.name}|14!         colour codes + a value in braces
    You have {num(gold)} gold.\       a trailing backslash = no line break
    **bold** becomes bright white, a line of just --- draws a rule,
    {{ and }} are literal braces

Colours are classic pipe codes: `|00`-`|07` dark, `|08`-`|15` bright,
`|16`-`|23` background. 0 black, 1 blue, 2 green, 3 cyan, 4 red, 5 magenta,
6 brown, 7 grey (+8 for the bright one).

## Variables

    gold, hp, name      plain names belong to the PLAYER, saved for ever
    t.guess             t. = temporary, forgotten on leaving the door
    g.jackpot           g. = global, shared by everyone who plays this door
    u.name u.id u.level u.sysop                      the caller (read-only)
    sys.date sys.day sys.hour sys.time sys.bbs       the clock (read-only)

A variable that was never set is 0.

## Directives

    @set gold = gold + 10          also  +=  and  -=
    @if hp <= 0 ... @elif ... @else ... @end
    @while t.i < 5 ... @end
    @goto scene                    jump
    @call scene  /  @return        subroutine (a scene that ends returns)
    @menu                          wait for ONE key, then act on it
      A -> attack                  go to a scene
      S -> call stats              call a scene, then return to the menu
      Q -> exit                    leave the door  (also: return, continue)
      * -> town                    any other key (omit to ignore other keys)
    @end
    @key t.yn "YN"                 wait for one of these keys and store it
    @input t.word 20               read a line (max 20 chars)
    @inputnum t.n 6                read digits only, as a number
    @pause                         <MORE>
    @cls                           clear the screen
    @art name                      show art/name.ans (or .txt)
    @anim name 120 2               play art/name.anim, 120 ms a frame, twice
    @delay 500                     wait half a second
    @fx shake    @fx flash:12      web-terminal effects (ignored elsewhere)
    @news "|14" + u.name + " did a thing"
                                   add a line to this door's shared news
    @shownews 10                   print the last 10 news lines
    @rem anything                  a comment        <!-- so is this -->
    @exit                          leave the door

## Expressions

    + - * /  // (whole-number divide)  %   == != < <= > >=   and or not  ( )
    "text" + 5 joins text. Functions:
    rand(a,b) chance(pct) min max abs int round clamp(x,lo,hi)
    len upper lower str num(n)->"1,234" pad(s,w) lpad(s,w) center(s,w)
    substr(s,start,len) repeat(s,n)
    iif(cond,a,b)  has("var")
    rows("table")  cell("table", row, "column")           rows count from 1
    pcount()  ptop("var", rank) -> player id  pget(id,"var")
    pset(id,"var",value)  pname(id)  pfind("name")

## Limits (the validator enforces these)

Only .md/.ans/.txt/.anim files, 128 KB each, 2 MB per door. No escape
sequences in scenes; art may use ANSI colour and cursor codes only. A door
that runs 60,000 steps or 3 seconds without asking the caller for a key is
stopped. One expression may hold about 200 chained or nested operations -
split longer ones over several @set lines. A door keeps at most 128 KB of
variables per player, and posts at most 5 @news lines per turn (the newest
300 are kept). You may install up to 5 doors of your own.

## Private or shared

A door you upload is private: only you can see and play it. Press **S** on
the door menu to share it with every caller on the board (your handle is
shown beside it), and **S** again to make it private. Each caller gets their
own saved variables; `g.` variables, `@news` and the `p...()` functions are
what they have in common. The sysop can switch off or remove any door.
