"""Clean only expired per-request workspaces, never the var symlink itself."""
from __future__ import print_function
import argparse
import os
import re
import time


def cleanup(root, apply=False):
    tmp = os.path.join(os.path.realpath(root), 'tmp')
    if os.path.islink(tmp):
        raise ValueError('Unexpected symlink')
    cutoff = time.time() - 86400
    for name in os.listdir(tmp):
        path = os.path.join(tmp, name)
        if not re.match(r'^weather-[a-f0-9]{32}\Z', name) or os.path.islink(path):
            continue
        if not os.path.isdir(path) or os.stat(path).st_mtime >= cutoff:
            continue
        files = [os.path.join(path, f) for f in os.listdir(path)]
        if any(os.path.islink(f) or not os.path.isfile(f) or
               os.stat(f).st_mtime >= cutoff for f in files):
            continue
        print(name)
        if apply:
            for f in files:
                os.unlink(f)
            os.rmdir(path)


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--apply', action='store_true')
    args = parser.parse_args()
    cleanup(os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'var'), args.apply)
