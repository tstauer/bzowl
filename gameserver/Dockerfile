# Builds and tests the game server plugin (make test-plugin). Nothing of it runs on the website.
FROM alpine:3 AS tests
RUN apk add --no-cache g++ make
COPY gameserver /src/gameserver
COPY tests/fixtures/match-api /src/examples
WORKDIR /src/gameserver
RUN make -j4 -f tests/Makefile
CMD ["env", "EXAMPLES=/src/examples", "./build/plugin-tests"]

# The plugin in a real game server. Needs the source of BZFlag next to this repository's files:
#   docker build -f gameserver/Dockerfile --build-context bzflag=bzflag .
FROM alpine:3 AS build
RUN apk add --no-cache autoconf automake c-ares-dev curl-dev g++ libtool make zlib-dev
RUN adduser -S builder
USER builder
WORKDIR /home/builder/bzflag
COPY --from=bzflag --chown=builder:nogroup . .
RUN ./autogen.sh && ./configure --disable-bzadmin --disable-client
RUN make -j4 -C src
COPY --chown=builder:nogroup gameserver/leagueMatches plugins/leagueMatches
RUN ./autogen.sh && ./configure --disable-bzadmin --disable-client --enable-custom-plugins=leagueMatches
RUN make -C plugins/plugin_utils && make -C plugins/leagueMatches CXXFLAGS="-O2 -g -Wall -Wextra"

FROM alpine:3 AS fast-clock
RUN apk add --no-cache gcc musl-dev
COPY gameserver/trial/fast_clock.c .
RUN gcc -shared -fPIC -O2 -Wall -Wextra -o /fast_clock.so fast_clock.c

FROM alpine:3 AS trial
RUN apk add --no-cache c-ares libcurl libgcc libstdc++ zlib python3
COPY --from=build /home/builder/bzflag/src/bzfs/bzfs /usr/local/bin/
COPY --from=build /home/builder/bzflag/plugins/leagueMatches/.libs/leagueMatches.so /usr/local/lib/bzflag/
COPY --from=fast-clock /fast_clock.so /usr/local/lib/
COPY gameserver/trial /trial
WORKDIR /trial
