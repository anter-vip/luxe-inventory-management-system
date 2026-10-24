#!/bin/bash
# Luxe Inventory — وقف اللي شغّله start.command
cd "$(dirname "$0")" || exit 1

NAME="Luxe Inventory"
stopped=0
if [ -f .server.pid ]; then
  kill "$(cat .server.pid)" 2>/dev/null && stopped=1
  rm -f .server.pid
fi
pkill -f "php -S 127.0.0.1:8888" 2>/dev/null && stopped=1
if [ "$stopped" = 1 ]; then echo "⏹ $NAME اتقفل."; else echo "ℹ️  مفيش حاجة شغالة من $NAME."; fi
exit 0
