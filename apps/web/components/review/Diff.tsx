import type { DiffOp } from '@qlm/contracts';
import s from './review.module.css';

/** Fark görünümü: silinenler üstü çizili, eklenenler altı çizili (renge dayanmaz). */
export function Diff({ ops }: { ops: DiffOp[] }) {
  return (
    <p className={s.diffBox}>
      {ops.map((o, i) =>
        o.t === 'same' ? (
          // biome-ignore lint/suspicious/noArrayIndexKey: fark parçaları sıralıdır, kimlikleri yoktur
          <span key={i}>{o.text}</span>
        ) : o.t === 'del' ? (
          // biome-ignore lint/suspicious/noArrayIndexKey: fark parçaları sıralıdır, kimlikleri yoktur
          <del key={i} className={s.del}>
            {o.text}
          </del>
        ) : (
          // biome-ignore lint/suspicious/noArrayIndexKey: fark parçaları sıralıdır, kimlikleri yoktur
          <ins key={i} className={s.add}>
            {o.text}
          </ins>
        ),
      )}
    </p>
  );
}
