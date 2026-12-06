#!/bin/zsh
# fig.sh SRC X Y W H OUT  -> grayscale-ish small jpeg crop
src=$1; x=$2; y=$3; w=$4; h=$5; out=$6
sips -c $h $w --cropOffset $y $x "$src" --out fig/_t.jpg >/dev/null 2>&1
m=$(( w > h ? w : h )); z=$(( m > 520 ? 520 : m ))
sips -Z $z -s format jpeg -s formatOptions 55 fig/_t.jpg --out "fig/$out" >/dev/null 2>&1
ls -la "fig/$out" | awk '{print $5, $9}'
