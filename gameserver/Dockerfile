# Builds and tests the game server plugin (make test-plugin). Nothing of it runs on the website.
FROM alpine:3 AS tests
RUN apk add --no-cache g++ make
COPY gameserver /src/gameserver
COPY tests/fixtures/match-api /src/examples
WORKDIR /src/gameserver
RUN make -j4 -f tests/Makefile
CMD ["env", "EXAMPLES=/src/examples", "./build/plugin-tests"]
