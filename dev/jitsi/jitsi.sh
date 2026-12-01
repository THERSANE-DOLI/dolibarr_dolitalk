#!/bin/sh
# Jitsi Meet server for the calls of DoliTalk (docker-compose.yml: docker-jitsi-meet, four containers).
#
#   dev/jitsi/jitsi.sh init <public address> [public IP]   settings: token authentication, random keys
#   dev/jitsi/jitsi.sh start | stop | status | logs
#   dev/jitsi/jitsi.sh dolibarr                            what to type in the setup of DoliTalk
#
# Example: dev/jitsi/jitsi.sh init https://meet.example.com 203.0.113.10
#   <public address>: https address the browsers open (a proxy with TLS in front, see nginx.conf.example);
#   [public IP]: IP of the server seen from the Internet, given to the browsers for the media (UDP 10000), needed
#   behind a NAT. Only the users of Dolibarr open rooms: DoliTalk signs a token (JWT) with the secret of the settings.
# Settings and data in JITSI_DATA (~/.dolitalk-jitsi): never in the folder of the module, which the web server of
# Dolibarr may serve (keys, certificate). Environment: JITSI_HTTP_PORT (8000), JITSI_HTTPS_PORT (8443), both on
# 127.0.0.1 only (the proxy in front).
SELF=$0
cd "$(dirname "$0")" || exit 1
VERSION=stable-11248-3
DATA=${JITSI_DATA:-$HOME/.dolitalk-jitsi}
ENVFILE=$DATA/.env
compose() {
	docker compose -p dolitalk-jitsi --env-file "$ENVFILE" "$@"
}

secret() {
	head -c 48 /dev/urandom | base64 | tr -d '/+=\n' | cut -c1-"$1"
}
value() {
	sed -n "s/^$1=//p" "$ENVFILE"
}

case "$1" in
	init)
		URL=$2
		IP=$3
		if ! echo "$URL" | grep -Eq '^https://[A-Za-z0-9.-]{1,200}(:[0-9]{1,5})?$'; then
			echo "Usage: $0 init <public address https://meet.example.com> [public IP]" >&2
			exit 1
		fi
		if [ -n "$IP" ] && ! echo "$IP" | grep -Eq '^[0-9a-fA-F.:]{3,45}$'; then
			echo "The public IP is not an IP address: $IP" >&2
			exit 1
		fi
		if [ -e "$ENVFILE" ]; then
			echo "Settings exist already ($ENVFILE): remove the folder $DATA to start again (new keys)" >&2
			exit 1
		fi
		TZONE=$(cat /etc/timezone 2>/dev/null || echo UTC)
		umask 077
		mkdir -p "$DATA"
		cat > "$ENVFILE" <<ENV
# Jitsi Meet for DoliTalk (jitsi.sh init, $(date +%F)): readable by you only, never in Git
JITSI_IMAGE_VERSION=$VERSION
CONFIG=$DATA/config
TZ=$TZONE
PUBLIC_URL=$URL
# Web on this server only: the proxy with TLS in front gives the public address
HTTP_PORT=127.0.0.1:${JITSI_HTTP_PORT:-8000}
HTTPS_PORT=127.0.0.1:${JITSI_HTTPS_PORT:-8443}
ENABLE_LETSENCRYPT=0
ENABLE_HTTP_REDIRECT=0
# Media of the calls: UDP 10000 open to the Internet, the public IP given to the browsers
JVB_PORT=10000
${IP:+JVB_ADVERTISE_IPS=$IP}
# Only the users of Dolibarr open rooms: token signed by DoliTalk (aud jitsi, iss the application id)
ENABLE_AUTH=1
ENABLE_GUESTS=0
AUTH_TYPE=jwt
JWT_APP_ID=dolitalk
JWT_APP_SECRET=$(secret 48)
JWT_ACCEPTED_ISSUERS=dolitalk
JWT_ACCEPTED_AUDIENCES=jitsi
# Inside the containers only
JICOFO_AUTH_PASSWORD=$(secret 32)
JVB_AUTH_PASSWORD=$(secret 32)
JIGASI_XMPP_PASSWORD=$(secret 32)
JIGASI_TRANSCRIBER_PASSWORD=$(secret 32)
JIBRI_RECORDER_PASSWORD=$(secret 32)
JIBRI_XMPP_PASSWORD=$(secret 32)
RESTART_POLICY=unless-stopped
ENV
		umask 022
		for d in web/custom-ca storage/web storage/transcripts storage/prosody tmp/web-load-test prosody/config \
			prosody/custom-ca prosody/prosody-plugins-custom jicofo/custom-ca jvb/custom-ca; do
			mkdir -p "$DATA/config/$d"
		done
		echo "Settings written in $ENVFILE. Next: $0 start, the proxy (nginx.conf.example), then $0 dolibarr"
		;;
	start)
		if [ ! -e "$ENVFILE" ]; then
			echo "No settings: $0 init <public address> first" >&2
			exit 1
		fi
		compose up -d && echo "Jitsi Meet: $(value PUBLIC_URL) (web on 127.0.0.1:$(value HTTP_PORT | sed 's/.*://'), media UDP $(value JVB_PORT))"
		;;
	stop)
		compose down
		;;
	status)
		compose ps
		;;
	logs)
		compose logs --tail 100 -f
		;;
	dolibarr)
		if [ ! -e "$ENVFILE" ]; then
			echo "No settings: $0 init <public address> first" >&2
			exit 1
		fi
		echo "Setup > Modules > DoliTalk:"
		printf '  %-40s%s\n' "Video service for the calls:" "Jitsi Meet" \
			"Jitsi Meet: address of the server:" "$(value PUBLIC_URL)" \
			"Jitsi Meet: application id:" "$(value JWT_APP_ID)" \
			"Jitsi Meet: secret of the application:" "$(value JWT_APP_SECRET)"
		echo "The secret signs the tokens: type it in DoliTalk only, never elsewhere."
		;;
	*)
		sed -n '2,15p' "$(basename "$SELF")" | sed 's/^# \{0,1\}//'
		exit 1
		;;
esac
