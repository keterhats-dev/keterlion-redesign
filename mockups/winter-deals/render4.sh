#!/bin/bash
# usage: render4.sh name... (ad4.html#name -> out4/name.png), then builds out4/sheet.jpg
cd "$(dirname "$0")"; mkdir -p out4; W=$(pwd -W); T=$(cd "$TEMP" && pwd -W)
r(){ timeout 40 "/c/Program Files (x86)/Microsoft/Edge/Application/msedge.exe" --headless=new --disable-gpu --hide-scrollbars --allow-file-access-from-files --user-data-dir="$T/kl-ad-$1" --window-size=1080,1350 --virtual-time-budget=4000 --screenshot="$W/out4/$1.png" "file:///$W/ad4.html#$1" >/dev/null 2>&1; }
n=0; for k in "$@"; do r $k & n=$((n+1)); [ $((n%3)) = 0 ] && wait; done; wait
cd out4 && ffmpeg -v error -y -i longs.png -i set.png -i drop.png -i colors.png -filter_complex "[0]scale=640:-1,pad=660:800:0:0:0xdddddd[a];[1]scale=640:-1,pad=660:800:0:0:0xdddddd[b];[2]scale=640:-1,pad=660:800:0:0:0xdddddd[c];[3]scale=640:-1[d];[a][b][c][d]hstack=4" -frames:v 1 -q:v 3 sheet.jpg </dev/null
