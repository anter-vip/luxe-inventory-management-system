#!/bin/bash
# Luxe Inventory — شغّل المشروع محليًا بدبل-كل على الملف ده (أو من التيرمينال: ./start.command)
# محتاج MySQL على 127.0.0.1:8889 (root/root, database: inventory_db) — حمّل database.sql مرة واحدة
cd "$(dirname "$0")" || exit 1

NAME="Luxe Inventory"
URL="http://127.0.0.1:8888"
LOG=".server.log"
PIDFILE=".server.pid"

if [ -n "$URL" ] && curl -s -o /dev/null --max-time 2 "$URL"; then
  echo "$NAME شغال بالفعل — بفتحه في المتصفح: $URL"
  open "$URL" 2>/dev/null || true
  exit 0
fi

echo "بشغّل $NAME ..."
nohup php -S 127.0.0.1:8888 > "$LOG" 2>&1 &
echo $! > "$PIDFILE"

up=""
for _ in $(seq 1 12); do
  if [ -z "$URL" ] || curl -s -o /dev/null --max-time 2 "$URL"; then up=1; break; fi
  sleep 1
done

if [ -n "$up" ]; then
  echo "✅ $NAME${URL:+ — $URL}"
  echo "   اللوج: $LOG     |   الإيقاف: ./stop.command"
  [ -n "$URL" ] && open "$URL" 2>/dev/null
else
  echo "⚠️  السيرفر مردش خلال 12 ثانية — آخر سطور اللوج:"
  tail -15 "$LOG" 2>/dev/null
fi
