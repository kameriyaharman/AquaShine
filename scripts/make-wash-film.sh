#!/bin/sh
# Joins the shop's own clips, in the order of the stages, into the film on the home page (public/landing/s2-wash.*).
# Usage: sh scripts/make-wash-film.sh <folder with received.mp4, washing.mp4, detailing.mp4, ready.mp4>
# Prints the second where each clip starts (ready.mp4 covers Check and then Ready): copy those and the total into STEPS and LENGTH in resources/js/public/Landing.jsx.
set -e
src=${1:?folder with the clips}; out="$(dirname "$0")/../public/landing/s2-wash"
# clip, first second, length. The first 1.7 s of "received" are left out: the customer's number plate can be read there.
set -- received:1.7:5 washing:0:13.5 detailing:0:4.5 ready:0:8
n=0; at=0; in=; look=; join=
for c in "$@"; do
    name=${c%%:*}; rest=${c#*:}; from=${rest%:*}; len=${rest#*:}
    in="$in -ss $from -t $len -i $src/$name.mp4"
    # the clips came through WhatsApp at 848x480 with a thin black line above and below
    look="$look[$n:v]crop=844:474,hqdn3d=3:3:7:7,scale=1280:720:flags=lanczos,unsharp=5:5:.6:5:5:0,fps=30,format=yuv420p,settb=AVTB[c$n];"
    if [ $n -gt 0 ]; then
        [ $n -eq 1 ] && prev=c0 || prev="x$((n - 1))"
        join="$join[$prev][c$n]xfade=duration=0.3:offset=$at[x$n];"
    fi
    echo "$name starts at $at"
    at=$(awk "BEGIN{print $at + $len - 0.3}"); n=$((n + 1))
done
echo "total $(awk "BEGIN{print $at + 0.3}")"
f="$look${join%;}"; last="[x$((n - 1))]"
ffmpeg -v error -y $in -filter_complex "$f" -map "$last" -an -c:v libx264 -crf 29 -preset slow -g 60 -movflags +faststart "$out.mp4"
ffmpeg -v error -y $in -filter_complex "$f" -map "$last" -an -c:v libvpx-vp9 -b:v 0 -crf 44 -row-mt 1 -cpu-used 3 -g 60 "$out.webm"
ffmpeg -v error -y -ss 11.2 -i "$out.mp4" -frames:v 1 -q:v 80 "$out.webp"
