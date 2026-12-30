#!/bin/bash
# usage: render5.sh name... (ad5.html#name -> out5/name.png), then builds out5/sheet.jpg
cd "$(dirname "$0")"; mkdir -p out5; W=$(pwd -W); T=$(cd "$TEMP" && pwd -W)
r(){ timeout 40 "/c/Program Files (x86)/Microsoft/Edge/Application/msedge.exe" --headless=new --disable-gpu --hide-scrollbars --allow-file-access-from-files --user-data-dir="$T/kl-ad-$1" --window-size=1080,1350 --virtual-time-budget=4000 --screenshot="$W/out5/$1.png" "file:///$W/ad5.html#$1" >/dev/null 2>&1; }
n=0; for k in "$@"; do r $k & n=$((n+1)); [ $((n%4)) = 0 ] && wait; done; wait
cd out5 && ffmpeg -v error -y $(for k in shirts duo green looks all three four; do echo -i $k.png; done) -filter_complex "$(for j in 0 1 2 3 4 5 6; do printf "[$j]scale=560:-1,pad=580:720:0:0:0xdddddd[p$j];"; done)[p0][p1][p2][p3][p4][p5][p6]xstack=inputs=7:layout=0_0|580_0|1160_0|1740_0|580_720|1160_720|1740_720:fill=0xdddddd" -frames:v 1 -q:v 3 sheet.jpg </dev/null
