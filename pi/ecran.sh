#!/bin/bash
# ══════════════════════════════════════════════════════════════════════════════
# ecran.sh — Surveille le navigateur qui affiche le calendrier sur un Raspberry Pi
#
#  1. Lance le navigateur en plein écran sur l'adresse du calendrier, et le relance s'il s'arrête
#  2. Détecte une page figée (processeur inactif trop longtemps) et la recharge
#  3. Recharge la page une fois par jour à l'heure choisie
#  4. Si le serveur du calendrier ne répond pas, attend qu'il revienne avant de recharger
#
# Installation :
#  cp planifiez-et-partagez.conf.exemple ~/planifiez-et-partagez.conf   (puis adapter URL et NAVIGATEUR)
#  chmod +x ecran.sh recharger.sh
#  crontab -e  →  @reboot sleep 30 && $HOME/planifiez-et-partagez/pi/ecran.sh
# Outils nécessaires : curl, xdotool (sudo apt install xdotool)
# ══════════════════════════════════════════════════════════════════════════════

CONF="${CALENDRIER_CONF:-$HOME/planifiez-et-partagez.conf}"
[ -f "$CONF" ] || CONF="$HOME/calendrier-ecran.conf"   # ancien nom, avant le 30/12/2026
[ -f "$CONF" ] || { echo "Fichier de réglages introuvable : $HOME/planifiez-et-partagez.conf" >&2; exit 1; }
# shellcheck source=/dev/null
. "$CONF"
NAVIGATEUR="${NAVIGATEUR:-chromium}"
LOG="${LOG:-$HOME/planifiez-et-partagez.log}"
export DISPLAY="${DISPLAY:-:0}"
DOSSIER="$(cd "$(dirname "$0")" && pwd)"

SEUIL_INACTIF=3   # 3 contrôles × 5 min de processeur à 0 % = page probablement figée
COMPTE_INACTIF=0
DERNIER_JOUR_RECHARGE=""

log() {
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] $1" >> "$LOG"
    tail -200 "$LOG" > "$LOG.tmp" && mv "$LOG.tmp" "$LOG"
}

pid_navigateur() { pgrep -f "$NAVIGATEUR" | head -1; }

log "=== ecran.sh démarré ($NAVIGATEUR) ==="

while true; do
    # ── Le navigateur tourne-t-il ? ──────────────────────────────────────────
    if [ -z "$(pid_navigateur)" ]; then
        log "Navigateur absent → démarrage"
        "$DOSSIER/recharger.sh" demarrer
        COMPTE_INACTIF=0
        sleep 30
        continue
    fi

    # ── Rechargement quotidien ───────────────────────────────────────────────
    if [ -n "$HEURE_RECHARGE" ] && [ "$(date '+%H')" = "$HEURE_RECHARGE" ] && [ "$DERNIER_JOUR_RECHARGE" != "$(date '+%F')" ]; then
        log "Rechargement quotidien"
        "$DOSSIER/recharger.sh"
        DERNIER_JOUR_RECHARGE="$(date '+%F')"
    fi

    # ── Page figée ? (processeur mesuré sur 3 secondes) ──────────────────────
    PID=$(pid_navigateur)
    if [ -n "$PID" ]; then
        CPU=$(top -b -n 2 -d 3 -p "$PID" 2>/dev/null | awk -v p="$PID" '$1==p{c=$9} END{print c}' | tr ',' '.')
        if [ "${CPU%.*}" -lt 1 ] 2>/dev/null; then
            COMPTE_INACTIF=$((COMPTE_INACTIF + 1))
            log "Processeur inactif (${CPU}%) — $COMPTE_INACTIF/$SEUIL_INACTIF"
            if [ "$COMPTE_INACTIF" -ge "$SEUIL_INACTIF" ]; then
                log "Page probablement figée → rechargement"
                "$DOSSIER/recharger.sh"
                COMPTE_INACTIF=0
            fi
        else
            COMPTE_INACTIF=0
        fi
    fi

    # ── Le serveur du calendrier répond-il ? ─────────────────────────────────
    CODE=$(curl -s -o /dev/null -w "%{http_code}" --max-time 8 "$URL" 2>/dev/null)
    if [ "$CODE" != "200" ]; then
        log "Serveur injoignable (HTTP $CODE) → nouvel essai dans 60 s"
        sleep 60
        CODE=$(curl -s -o /dev/null -w "%{http_code}" --max-time 8 "$URL" 2>/dev/null)
        [ "$CODE" = "200" ] && { log "Serveur revenu → rechargement"; "$DOSSIER/recharger.sh"; }
        continue
    fi

    sleep 300
done
