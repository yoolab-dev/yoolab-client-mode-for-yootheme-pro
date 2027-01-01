"""One lab site as attack.py and faults.py reach it from outside the browser: commands in its containers, its PHP log."""

import secrets
import signal
import subprocess
import sys
import time
from functools import cache
from pathlib import Path

HERE = Path(__file__).parent
TARGET = (sys.argv[1:] or ["wordpress"])[0]
JOOMLA = not TARGET.startswith("wordpress")  # a name that starts with "wordpress" is a WordPress site, any other a Joomla site
DATABASE = {"wordpress": "wordpress", "wordpress-php86": "wordpress86", "joomla": "joomla6", "joomla54": "joomla54", "joomla-php85": "joomla85"}.get(TARGET)
signal.signal(signal.SIGTERM, lambda *_: sys.exit(1))  # so that a stopped run repairs the site too


def command(*args):
    done = subprocess.run(args, capture_output=True, text=True, stdin=subprocess.DEVNULL)
    if done.returncode:
        raise RuntimeError(f"{args}: {done.stdout[-400:]} {done.stderr[-600:]}")
    return done.stdout


@cache
def container(service):
    return command(str(HERE / "lab/compose.sh"), "ps", "-q", service).strip() or sys.exit(f"lab: {service} is not running (start it with tests/e2e/lab/setup.sh)")


def inside(*args, service=TARGET):
    """Runs a command in a container of the lab; Docker itself needs half the time `compose exec` does, and there are a thousand of them."""
    return command("docker", "exec", container(service), *args)


def shell(script, *args):
    return inside("sh", "-c", script, "sh", *args)


def wp(*args):
    """Each WordPress site has a wp-cli of its own: wp-cli, wp-cli-php86."""
    return inside("wp", *args, service="wp-cli" + TARGET.removeprefix("wordpress"))


def seed(*args):
    """seed-*.php: the users and the test page again; what it prints. On Joomla as the web server's user, see `seed` in lib.sh."""
    if JOOMLA:
        return command("docker", "exec", "-u", "www-data", container(TARGET), "php", "/tests/seed-joomla.php", *args)
    return wp("eval-file", "/tests/seed-wordpress.php")


def log_mark():
    """Where the PHP log ends now. WordPress has a file of its own; on Joomla it is the container's output, which gets a line of its own."""
    if not JOOMLA:
        return str(int(shell("wc -c <wp-content/debug.log 2>/dev/null || echo 0")) + 1)
    line = f"e2e-mark-{secrets.token_hex(8)}"
    shell('echo "$1" >/proc/1/fd/2', line)
    return line


def php_log(start):
    """What was logged since then. Docker collects the output with a delay: a second line, written now, shows that nothing is missing."""
    if not JOOMLA:
        return shell(f"tail -c +{start} wp-content/debug.log 2>/dev/null || true")
    end = log_mark()
    for _ in range(200):
        done = subprocess.run(["docker", "logs", "--since", "10m", container(TARGET)], stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True, check=True)
        if start in done.stdout and end in done.stdout:
            return done.stdout.split(start, 1)[1].split(end, 1)[0]
        time.sleep(0.05)
    raise RuntimeError("the site's log does not show the lines written into it")


def look_at_files(every_request):
    """PHP looks at changed files every 2 s, and faults.py changes them all the time. Everything else runs with that default, as real sites do:
    it counts in the load test and in an update."""
    ini = "/usr/local/etc/php/conf.d/zz-e2e.ini"
    shell(f"echo opcache.revalidate_freq=0 >{ini}" if every_request else f"rm -f {ini}")
    shell("apache2ctl graceful 2>/dev/null")
