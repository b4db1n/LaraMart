#!/usr/bin/env bash
# LaraMart Ortak Cross-Platform Kutuphanesi (Linux & macOS — Bash 3.2+ uyumlu)
# Renk, simge, gizlilik korumali loglama, insanca hata, OS/dagitim algilama, onay, kilit.

set -euo pipefail

export LC_ALL="${LC_ALL:-C.UTF-8}"
APP_VERSION="1.0.0"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(cd "$SCRIPT_DIR/../.." && pwd)"
LOG_DIR="$PROJECT_ROOT/logs"
LOG_FILE="$LOG_DIR/last-run.log"
MANIFEST_FILE="$PROJECT_ROOT/.install-manifest.json"
LOCK_FILE="$PROJECT_ROOT/.laramart.lock"

DRY_RUN=0
NON_INTERACTIVE=0
QUIET_MODE=0
VERBOSE_MODE=0
PLAIN_MODE=0
LANG_CODE="${LARAMART_LANG:-tr}"

# Ortak CLI bayraklarini ayristirir
parse_common_flags() {
    for arg in "$@"; do
        case "$arg" in
            --dry-run) DRY_RUN=1 ;;
            --yes|--non-interactive) NON_INTERACTIVE=1 ;;
            --quiet) QUIET_MODE=1 ;;
            --verbose) VERBOSE_MODE=1 ;;
            --plain|--no-color) PLAIN_MODE=1 ;;
            --lang=en) LANG_CODE="en" ;;
            --lang=tr) LANG_CODE="tr" ;;
        esac
    done
}

# Dil dosyasini yukler
load_language() {
    local lang_file="$PROJECT_ROOT/scripts/shared/lang/${LANG_CODE}.sh"
    if [ -f "$lang_file" ]; then
        # shellcheck source=/dev/null
        . "$lang_file"
    else
        # shellcheck source=/dev/null
        . "$PROJECT_ROOT/scripts/shared/lang/tr.sh"
    fi
}

# Terminal renk ve simge destegini hazirlar
init_colors() {
    if [ -n "${NO_COLOR:-}" ] || [ "$PLAIN_MODE" -eq 1 ] || [ ! -t 1 ]; then
        C_RESET=""
        C_GREEN=""
        C_YELLOW=""
        C_RED=""
        C_CYAN=""
        C_BOLD=""
        SYM_OK="[TAMAM]"
        SYM_WARN="[UYARI]"
        SYM_ERR="[HATA]"
        SYM_INFO="[BILGI]"
    else
        C_RESET=$'\033[0m'
        C_GREEN=$'\033[32m'
        C_YELLOW=$'\033[33m'
        C_RED=$'\033[31m'
        C_CYAN=$'\033[36m'
        C_BOLD=$'\033[1m'
        SYM_OK="✔"
        SYM_WARN="⚠"
        SYM_ERR="✘"
        SYM_INFO="ℹ"
    fi
}

# Log dosyasindaki kisisel bilgileri maskeler ve rotasyon uygular
init_logging() {
    mkdir -p "$LOG_DIR"
    if [ -f "$LOG_FILE" ]; then
        local size_bytes
        size_bytes=$(wc -c < "$LOG_FILE" 2>/dev/null || echo 0)
        if [ "$size_bytes" -gt 1048576 ]; then
            mv "$LOG_FILE" "${LOG_FILE}.old"
        fi
    fi
    chmod 600 "$LOG_FILE" 2>/dev/null || true
    log_raw "=== LaraMart v${APP_VERSION} | $(date '+%Y-%m-%d %H:%M:%S') | OS: $(uname -s) $(uname -m) ==="
}

# Hassas bilgileri maskeleyerek yalnizca duz metin log yazar
log_raw() {
    local text="$1"
    local current_user="${USER:-user}"
    local current_host
    current_host="$(hostname 2>/dev/null || echo host)"
    local masked="$text"

    masked="${masked//"$HOME"/[EV_DIZINI]}"
    masked="${masked//"$current_user"/[KULLANICI]}"
    masked="${masked//"$current_host"/[BILGISAYAR]}"
    masked="$(printf '%s' "$masked" | sed -E \
        -e 's/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/[EPOSTA]/g' \
        -e 's/[0-9]{1,3}(\.[0-9]{1,3}){3}/[IP_ADRESI]/g' \
        -e 's/(APP_KEY|PASSWORD|SECRET|TOKEN|API_KEY)=[^[:space:]]+/\1=[GIZLENDI]/gi' \
    )"

    printf '%s\n' "$masked" >> "$LOG_FILE"
}

print_header() {
    local title="$1"
    log_raw "--- $title ---"
    if [ "$QUIET_MODE" -eq 0 ]; then
        printf '\n%s%s============================================================%s\n' "$C_CYAN" "$C_BOLD" "$C_RESET"
        printf '%s%s  %s%s\n' "$C_CYAN" "$C_BOLD" "$title" "$C_RESET"
        printf '%s%s============================================================%s\n\n' "$C_CYAN" "$C_BOLD" "$C_RESET"
    fi
}

print_ok() {
    local msg="$1"
    log_raw "[TAMAM] $msg"
    if [ "$QUIET_MODE" -eq 0 ]; then
        printf '%s%s %s%s\n' "$C_GREEN" "$SYM_OK" "$msg" "$C_RESET"
    fi
}

print_warn() {
    local msg="$1"
    log_raw "[UYARI] $msg"
    printf '%s%s %s%s\n' "$C_YELLOW" "$SYM_WARN" "$msg" "$C_RESET"
}

print_info() {
    local msg="$1"
    log_raw "[BILGI] $msg"
    if [ "$QUIET_MODE" -eq 0 ]; then
        printf '%s%s %s%s\n' "$C_CYAN" "$SYM_INFO" "$msg" "$C_RESET"
    fi
}

# Insanca 3 sorulu hata mesaji (Ne oldu, Neden oldu, Ne yapmaliyim)
print_human_error() {
    local code="$1"
    local what="$2"
    local why="$3"
    local next_step="$4"
    log_raw "[HATA:$code] Ne oldu: $what | Neden: $why | Cozum: $next_step"
    printf '\n%s%s [%s] %s%s\n' "$C_RED" "$SYM_ERR" "$code" "$what" "$C_RESET" >&2
    printf '%s  Neden oldu: %s%s\n' "$C_YELLOW" "$why" "$C_RESET" >&2
    printf '%s  Simdi ne yapmalisiniz: %s%s\n\n' "$C_CYAN" "$next_step" "$C_RESET" >&2
}

# Ilerleme cubugu cizer
print_progress() {
    local step="$1"
    local total="$2"
    local label="$3"
    local pct=$(( step * 100 / total ))
    local filled=$(( pct / 5 ))
    local empty=$(( 20 - filled ))
    local bar=""
    local i=0
    while [ "$i" -lt "$filled" ]; do bar="${bar}#"; i=$((i + 1)); done
    i=0
    while [ "$i" -lt "$empty" ]; do bar="${bar}-"; i=$((i + 1)); done
    log_raw "[ILERLEME %${pct}] ($step/$total) $label"
    if [ "$QUIET_MODE" -eq 0 ]; then
        printf '%s[%s] %3d%% (%d/%d) %s%s\n' "$C_CYAN" "$bar" "$pct" "$step" "$total" "$label" "$C_RESET"
    fi
}

# Acik kullanici onayi (E/H) alir
confirm_action() {
    local question="$1"
    if [ "$NON_INTERACTIVE" -eq 1 ]; then
        print_info "Otomatik onay (--yes): $question"
        return 0
    fi
    printf '\n%s%s [E/h]: %s' "$C_BOLD" "$question" "$C_RESET"
    local answer=""
    read -r answer || return 1
    case "$answer" in
        e|E|evet|EVET|y|Y|yes|YES) return 0 ;;
        *) return 1 ;;
    esac
}

# Isletim sistemi, dagitim, immutable, init ve paket yoneticisini algilar
detect_platform() {
    OS_TYPE="$(uname -s)"
    OS_ARCH="$(uname -m)"
    DISTRO_ID="unknown"
    DISTRO_NAME="$OS_TYPE"
    DISTRO_VERSION=""
    PKG_MANAGER="none"
    IS_IMMUTABLE=0
    INIT_SYSTEM="unknown"
    DISPLAY_SERVER="${XDG_SESSION_TYPE:-headless}"
    DESKTOP_ENV="${XDG_CURRENT_DESKTOP:-none}"

    if [ "$OS_TYPE" = "Darwin" ]; then
        DISTRO_ID="macos"
        DISTRO_NAME="macOS"
        DISTRO_VERSION="$(sw_vers -productVersion 2>/dev/null || echo '')"
        INIT_SYSTEM="launchd"
        if command -v brew >/dev/null 2>&1; then
            PKG_MANAGER="brew"
        fi
    elif [ "$OS_TYPE" = "Linux" ]; then
        if [ -f /etc/os-release ]; then
            # shellcheck source=/dev/null
            . /etc/os-release
            DISTRO_ID="${ID:-linux}"
            DISTRO_NAME="${PRETTY_NAME:-Linux}"
            DISTRO_VERSION="${VERSION_ID:-}"
        fi

        if [ -f /run/ostree-booted ] || command -v rpm-ostree >/dev/null 2>&1; then
            IS_IMMUTABLE=1
            PKG_MANAGER="rpm-ostree"
        elif command -v apt-get >/dev/null 2>&1; then
            PKG_MANAGER="apt"
        elif command -v dnf >/dev/null 2>&1; then
            PKG_MANAGER="dnf"
        elif command -v pacman >/dev/null 2>&1; then
            PKG_MANAGER="pacman"
        fi

        if [ -d /run/systemd/system ]; then
            INIT_SYSTEM="systemd"
        elif command -v rc-service >/dev/null 2>&1; then
            INIT_SYSTEM="OpenRC"
        elif command -v sv >/dev/null 2>&1; then
            INIT_SYSTEM="runit"
        elif command -v s6-rc >/dev/null 2>&1; then
            INIT_SYSTEM="s6"
        elif command -v dinitctl >/dev/null 2>&1; then
            INIT_SYSTEM="dinit"
        else
            INIT_SYSTEM="sysvinit/other"
        fi
    fi
}

# Ayni anda iki kez calistirilmaya karsi kilit alir
acquire_lock() {
    if [ -f "$LOCK_FILE" ]; then
        print_human_error "E109" "$MSG_ALREADY_RUNNING" "$MSG_LOCK_REASON" "$MSG_LOCK_FIX"
        exit 1
    fi
    printf '%s\n' "$$" > "$LOCK_FILE"
    trap 'release_lock' EXIT INT TERM
}

# Kilidi guvenle serbest birakir
release_lock() {
    if [ -f "$LOCK_FILE" ]; then
        rm -f "$LOCK_FILE"
    fi
}

# Dosyanin SHA-256 ozetini cross-platform hesaplar
compute_sha256() {
    local target="$1"
    if command -v sha256sum >/dev/null 2>&1; then
        sha256sum "$target" | awk '{print $1}'
    elif command -v shasum >/dev/null 2>&1; then
        shasum -a 256 "$target" | awk '{print $1}'
    else
        echo "unavailable"
    fi
}
