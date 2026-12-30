"""Check synthetic panel exports with installed client binaries. No account or network required."""
import argparse
import json
from pathlib import Path
import subprocess
import tempfile

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--mihomo', default='mihomo')
parser.add_argument('--sing-box', default='sing-box')
parser.add_argument('--fixtures', type=Path, help='Output from php test/subscriptions.php fixtures')
args = parser.parse_args()
if args.fixtures:
    output = args.fixtures.read_text(encoding='utf-8')
else:
    output = subprocess.check_output(
        ['php', str(Path(__file__).with_name('subscriptions.php')), 'fixtures'], encoding='utf-8')
with tempfile.TemporaryDirectory() as directory:
    for label, section, command in [
        ('META', 'proxies', [args.mihomo, '-t', '-d', directory, '-f']),
        ('SING', 'outbounds', [args.sing_box, 'check', '-c']),
    ]:
        raw, = [line[5:] for line in output.splitlines() if line.startswith(label + ' ')]
        items = json.loads(raw)[section]
        required = {'vmess', 'ss' if label == 'META' else 'shadowsocks',
                    'hysteria2', 'tuic', 'trojan', 'vless', 'anytls'}
        if {item['type'] for item in items} != required:
            raise ValueError(label + ' protocol coverage changed')
        if any(item.get('network') == 'xhttp' for item in items) != (label == 'META'):
            raise ValueError(label + ' unexpected XHTTP filtering')
        path = Path(directory) / (label + '.json')
        path.write_text(raw, encoding='utf-8')
        subprocess.run(command + [str(path)], check=True, timeout=30)
        print(label, 'accepted', len(items), 'sample configurations')
