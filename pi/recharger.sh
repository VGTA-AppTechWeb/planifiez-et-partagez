#!/bin/bash
# recharger.sh — Recharge la page du calendrier (touche F5), ou (re)lance le navigateur en plein écran.
#   ./recharger.sh            → recharge (relance le navigateur s'il est absent)
#   ./recharger.sh demarrer   → relance le navigateur
# Peut aussi être appelé par cron :  0 13 * * * $HOME/planifiez-et-partagez/pi/recharger.sh
CONF="${CALENDRIER_CONF:-$HOME/planifiez-et-partagez.conf}"
[ -f "$CONF" ] || CONF="$HOME/calendrier-ecran.conf"   # ancien nom, avant le 30/12/2026
[ -f "$CONF" ] || { echo "Fichier de réglages introuvable : $HOME/planifiez-et-partagez.conf" >&2; exit 1; }
# shellcheck source=/dev/null
. "$CONF"
NAVIGATEUR="${NAVIGATEUR:-chromium}"
LOG="${LOG:-$HOME/planifiez-et-partagez.log}"
export DISPLAY="${DISPLAY:-:0}"

demarrer() {
    pkill -f "$NAVIGATEUR" 2>/dev/null
    sleep 3
    case "$NAVIGATEUR" in
        midori) midori -e Fullscreen "$URL" >/dev/null 2>&1 & ;;
        *)      "$NAVIGATEUR" --kiosk --noerrdialogs --disable-infobars --disable-session-crashed-bubble \
                    --check-for-update-interval=31536000 "$URL" >/dev/null 2>&1 & ;;
    esac
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] Navigateur démarré ($NAVIGATEUR)" >> "$LOG"
}

if [ "$1" = "demarrer" ]; then demarrer; exit 0; fi

FENETRE=$(xdotool search --onlyvisible --class "$NAVIGATEUR" 2>/dev/null | head -1)
if [ -n "$FENETRE" ]; then
    xdotool windowactivate --sync "$FENETRE" key F5
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] Page rechargée (F5)" >> "$LOG"
else
    demarrer
fi
