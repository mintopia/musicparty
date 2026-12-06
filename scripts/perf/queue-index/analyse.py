import sys, glob, json, collections, re
tag = sys.argv[1]; focus = sys.argv[2:] 
incl = collections.Counter(); total = 0; files = glob.glob(f'out/{tag}/*.collapsed')
qs = collections.Counter(); qt = collections.Counter(); tot_ms = []
for f in files:
    for line in open(f):
        stack, n = line.rstrip().rsplit(' ', 1); n = int(n); total += n
        frames = stack.split(';'); seen = set()
        for fr in frames:
            k = re.sub(r'^.*?/app/', '', fr)
            if k in seen: continue
            seen.add(k); incl[k] += n
    j = json.load(open(f.replace('.collapsed', '.json'))); tot_ms.append(j['total_ms'])
    for t, sql in j['queries']:
        s = re.sub(r'\d+', 'N', sql)[:110]; qs[s] += 1; qt[s] += t
n = len(files)
if n == 0: sys.exit(f'no profiles in out/{tag}')
print(f'{tag}: {n} profiles, mean total {sum(tot_ms)/n:.1f} ms, samples/profile {total/n:.0f} (0.5ms each)')
pat = re.compile('|'.join(focus)) if focus else re.compile(r'App\\|Middleware|Pulse|Sanctum|Session|Resource|Octane|DB|PDO|Redis|Cache|Lock|toArray|json')
for k, v in incl.most_common(400):
    if pat.search(k): print(f'{v/total*100:5.1f}%  {v*0.5/n:6.1f}ms  {k[:150]}')
print('-- queries/request')
for s, c in qt.most_common(20): print(f'{qs[s]/n:4.1f}x {c/n:6.2f}ms  {s}')
