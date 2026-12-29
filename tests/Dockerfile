# The image for the pretended server of tests/game.py: it runs the start command the way the usual images do. Its "java" is the pretended game.
# docker build -t byteprint-hytale-test:1 tests
FROM byteprint-game:1
USER root
COPY game.py /usr/local/share/hytale-game.py
RUN printf '#!/bin/sh\nexec python3 -u /usr/local/share/hytale-game.py "$@"\n' > /usr/local/bin/java && chmod 755 /usr/local/bin/java
USER container
CMD ["bash", "-c", "cd /home/container; START=$(echo \"${STARTUP}\" | sed -e 's/{{/${/g' -e 's/}}/}/g'); eval \"${START}\""]
