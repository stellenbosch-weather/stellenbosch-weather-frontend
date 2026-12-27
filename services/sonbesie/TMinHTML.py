#!/usr/bin/env python
import os
import sys
sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
from html_import import run

import argparse
argument_parser = argparse.ArgumentParser(description="Import Sonbesie minute readings")
argument_parser.add_argument('--records', type=int, help='Request this many recent records instead of automatic catch-up')
args = argument_parser.parse_args()
if args.records is not None and args.records <= 0:
    argument_parser.error('--records must be positive')

run(__file__, 'TMin', args.records)
