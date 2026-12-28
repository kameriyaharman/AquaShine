#!/bin/sh
# Cuts the film on the home page out of eight real clips by Tima Miroshnichenko on Pexels
# (free for commercial use, https://www.pexels.com/license/) and writes public/landing/wash.*
# Changing a length here also moves the stages: see STEPS in resources/js/public/Landing.jsx.
set -e
cd "$(dirname "$0")/.."
tmp=${1:-/tmp/wash-clips}; mkdir -p "$tmp"
# clip id, first second, length; "f" mirrors a clip so the car is on the right, clear of the words
set -- 6872469:4.5:3 6872073:1.6:4.2f 6873168:9.5:2.6 6872479:5:2.2 6873339:9:3.6f 6872093:1:2.6 6872064:0.5:2.4f 6872469:15:3.4
n=0; at=0; in=; look=; join=
for c in "$@"; do
    id=${c%%:*}; rest=${c#*:}; from=${rest%:*}; len=${rest#*:}; flip=
    case $len in *f) len=${len%f}; flip=hflip,;; esac
    [ -f "$tmp/$id.mp4" ] || curl -fsS -o "$tmp/$id.mp4" "https://videos.pexels.com/video-files/$id/$id-uhd_2560_1440_25fps.mp4"
    in="$in -ss $from -t $len -i $tmp/$id.mp4"
    look="$look[$n:v]${flip}fps=25,scale=1440:810,eq=gamma=1.38:contrast=1.06:saturation=1.3,colorbalance=bs=.03:bm=.02,format=yuv420p,settb=AVTB[c$n];"
    if [ $n -gt 0 ]; then
        [ $n -eq 1 ] && prev=c0 || prev="x$((n - 1))"
        join="$join[$prev][c$n]xfade=duration=0.3:offset=$at[x$n];"
    fi
    at=$(awk "BEGIN{print $at + $len - 0.3}"); n=$((n + 1))
done
f="$look${join%;}"; last="[x$((n - 1))]"
ffmpeg -v error -y $in -filter_complex "$f" -map "$last" -an -c:v libx264 -crf 27 -preset slow -g 50 -movflags +faststart public/landing/wash.mp4
ffmpeg -v error -y $in -filter_complex "$f" -map "$last" -an -c:v libvpx-vp9 -b:v 0 -crf 37 -row-mt 1 -cpu-used 3 -g 50 public/landing/wash.webm
ffmpeg -v error -y -i public/landing/wash.mp4 -ss 5.6 -frames:v 1 -q:v 78 public/landing/wash.webp
