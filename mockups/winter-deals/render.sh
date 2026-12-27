#!/bin/bash
# usage: render.sh name... (renders ad2.html#name to out2/name.png, 3 at a time)
cd "$(dirname "$0")"; mkdir -p out2; W=$(pwd -W); T=$(cd "$TEMP" && pwd -W)
r(){ timeout 40 "/c/Program Files (x86)/Microsoft/Edge/Application/msedge.exe" --headless=new --disable-gpu --hide-scrollbars --allow-file-access-from-files --user-data-dir="$T/kl-ad-$1" --window-size=1080,1350 --virtual-time-budget=4000 --screenshot="$W/out2/$1.png" "file:///$W/ad2.html#$1" >/dev/null 2>&1; }
n=0; for k in "$@"; do r $k & n=$((n+1)); [ $((n%3)) = 0 ] && wait; done; wait
