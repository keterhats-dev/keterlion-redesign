#!/bin/bash
# usage: render3.sh name... (ad3.html#name -> out3/name.png), then builds out3/sheet.jpg
cd "$(dirname "$0")"; mkdir -p out3; W=$(pwd -W); T=$(cd "$TEMP" && pwd -W)
r(){ timeout 40 "/c/Program Files (x86)/Microsoft/Edge/Application/msedge.exe" --headless=new --disable-gpu --hide-scrollbars --allow-file-access-from-files --user-data-dir="$T/kl-ad-$1" --window-size=1080,1350 --virtual-time-budget=4000 --screenshot="$W/out3/$1.png" "file:///$W/ad3.html#$1" >/dev/null 2>&1; }
n=0; for k in "$@"; do r $k & n=$((n+1)); [ $((n%3)) = 0 ] && wait; done; wait
cd out3 && ffmpeg -v error -y $(for k in bill dog mom set drop colors; do echo -i $k.png; done) -filter_complex "$(for j in 0 1 2 3 4 5; do printf "[$j]scale=640:-1,pad=660:820:0:0:0xdddddd[p$j];"; done)[p0][p1][p2][p3][p4][p5]xstack=inputs=6:layout=0_0|660_0|1320_0|0_820|660_820|1320_820" -frames:v 1 -q:v 3 sheet.jpg </dev/null
