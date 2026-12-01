# Jitsi Meet for the calls of DoliTalk

DoliTalk never carries voice nor video: a call opens a room at a video service. This folder runs
[Jitsi Meet](https://jitsi.org/jitsi-meet/) on a server of the company with Docker (the `docker-compose.yml` of
[docker-jitsi-meet](https://github.com/jitsi/docker-jitsi-meet), release `stable-11248-3`, unchanged), set so that
**only the users of Dolibarr open rooms**: DoliTalk signs a token (JWT) for each call, the server refuses the others.

## Needs

- A server with Docker and the Compose plugin (any Linux). The load grows with the people in calls at the same time
  and their video: start small and watch it.
- A name for it (`meet.example.com`) and its certificate, with a proxy in front: `nginx.conf.example`.
- **UDP 10000 open** from the Internet to this server: the voice and the video go there, never through the proxy.
  Without it, a call opens but nobody hears nor sees anybody.

## Install

```shell
dev/jitsi/jitsi.sh init https://meet.example.com 203.0.113.10   # public address, public IP of the server
dev/jitsi/jitsi.sh start
dev/jitsi/jitsi.sh dolibarr                                      # what to type in DoliTalk
```

- `init` writes the settings and random keys in `~/.dolitalk-jitsi` (`JITSI_DATA`), readable by you only. Never in the
  folder of the module: the web server of Dolibarr may serve it.
- The public IP is given to the browsers for the media. Needed when the server is behind a NAT (a box, a cloud with
  private addresses); it does no harm otherwise.
- The web container listens on `127.0.0.1:8000` only: the proxy gives the https address.
- The folder `dev/jitsi/` can be copied alone to the server of Jitsi: Dolibarr does not need to run there.

Then in **Setup > Modules > DoliTalk**: video service Jitsi Meet, the address, the application id and the secret
printed by `jitsi.sh dolibarr`. Start a call from a conversation: the room opens with the name of the user.

## Check

- A call from DoliTalk opens the room at once, without a login screen.
- The same address without its `?jwt=...` asks for a user and a password: rooms are refused to the others.
- Two people on two different networks (a phone in 4G) hear each other: UDP 10000 and the public IP are right.

## Daily

```shell
dev/jitsi/jitsi.sh status | logs | stop | start
```

- Update: take the `docker-compose.yml` of a newer release of docker-jitsi-meet, change the tag here and in
  `jitsi.sh` (`VERSION`, then `JITSI_IMAGE_VERSION` in `~/.dolitalk-jitsi/.env`), read the notes of the release,
  `jitsi.sh start`.
- New keys: `jitsi.sh stop`, remove `~/.dolitalk-jitsi`, `init` again, type the new secret in DoliTalk.

## Limits

- Some company networks block UDP: a TURN server is then needed (not set here, see the documentation of
  docker-jitsi-meet).
- Nothing is recorded: no recording, no transcription (the containers jibri and jigasi are not started).
- The operator of the server sees who calls whom and when (names given by the token), never what is said: to be
  written in the hosting contract when the server is not the company's.
