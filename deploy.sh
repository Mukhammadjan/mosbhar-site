#!/bin/bash
# Deploy MosBhar site to public_html and fetch images once
D=/home/mosbypvx/public_html
mkdir -p "$D/img"
/bin/cp -R site/. "$D/"
[ -s "$D/img/mep.jpg" ] || curl -sfL -o "$D/img/mep.jpg" "https://images.unsplash.com/photo-1621905251189-08b45d6a269e?w=1200&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/metall.jpg" ] || curl -sfL -o "$D/img/metall.jpg" "https://images.unsplash.com/photo-1598302936625-6075fbd98dd7?w=1200&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/neftgaz.jpg" ] || curl -sfL -o "$D/img/neftgaz.jpg" "https://images.unsplash.com/photo-1786532852011-443cba5dc9fe?w=1200&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/hero1.jpg" ] || curl -sfL -o "$D/img/hero1.jpg" "https://images.unsplash.com/photo-1541447271487-09612b3f49f7?w=1920&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/hero2.jpg" ] || curl -sfL -o "$D/img/hero2.jpg" "https://images.unsplash.com/photo-1570168007204-dfb528c6958f?w=1920&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/hero3.jpg" ] || curl -sfL -o "$D/img/hero3.jpg" "https://images.unsplash.com/photo-1520106212299-d99c443e4568?w=1920&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/cta.jpg" ] || curl -sfL -o "$D/img/cta.jpg" "https://images.unsplash.com/photo-1522071820081-009f0129c71c?w=1920&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/qurilish.jpg" ] || curl -sfL -o "$D/img/qurilish.jpg" "https://images.unsplash.com/photo-1504307651254-35680f356dfd?w=900&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/zavod.jpg" ] || curl -sfL -o "$D/img/zavod.jpg" "https://images.unsplash.com/photo-1567789884554-0b844b597180?w=900&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/texnik.jpg" ] || curl -sfL -o "$D/img/texnik.jpg" "https://images.unsplash.com/photo-1504328345606-18bbc8c9d7d1?w=900&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/logistika.jpg" ] || curl -sfL -o "$D/img/logistika.jpg" "https://images.unsplash.com/photo-1601584115197-04ecc0da31d7?w=900&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/ombor.jpg" ] || curl -sfL -o "$D/img/ombor.jpg" "https://images.unsplash.com/photo-1553413077-190dd305871c?w=1100&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/qishloq.jpg" ] || curl -sfL -o "$D/img/qishloq.jpg" "https://images.unsplash.com/photo-1530836369250-ef72a3f5cda8?w=900&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/xizmat.jpg" ] || curl -sfL -o "$D/img/xizmat.jpg" "https://images.unsplash.com/photo-1566073771259-6a8506099945?w=900&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/about.jpg" ] || curl -sfL -o "$D/img/about.jpg" "https://images.unsplash.com/photo-1521791136064-7986c2920216?w=1100&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/moskva.jpg" ] || curl -sfL -o "$D/img/moskva.jpg" "https://images.unsplash.com/photo-1512495039889-52a3b799c9bc?w=800&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/spb.jpg" ] || curl -sfL -o "$D/img/spb.jpg" "https://images.unsplash.com/photo-1556610961-2fecc5927173?w=800&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/qozon.jpg" ] || curl -sfL -o "$D/img/qozon.jpg" "https://images.unsplash.com/photo-1596484552834-6a58f850e0a1?w=800&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/dehli.jpg" ] || curl -sfL -o "$D/img/dehli.jpg" "https://images.unsplash.com/photo-1587474260584-136574528ed5?w=800&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/mumbay.jpg" ] || curl -sfL -o "$D/img/mumbay.jpg" "https://images.unsplash.com/photo-1570168007204-dfb528c6958f?w=800&q=70&fm=jpg&fit=crop" || true
[ -s "$D/img/panjob.jpg" ] || curl -sfL -o "$D/img/panjob.jpg" "https://images.unsplash.com/photo-1514222134-b57cbb8ce073?w=800&q=70&fm=jpg&fit=crop" || true
