import { BadRequestException, type PipeTransform } from '@nestjs/common';
import type { z } from 'zod';

/** Sözleşmedeki zod şemasıyla doğrular: @Query(new ZodPipe(HomeQuery)) */
export class ZodPipe<T extends z.ZodType> implements PipeTransform<unknown, z.infer<T>> {
  constructor(private readonly schema: T) {}
  transform(value: unknown): z.infer<T> {
    const r = this.schema.safeParse(value);
    if (r.success) return r.data;
    const fields: Record<string, string> = {};
    for (const i of r.error.issues) fields[i.path.join('.') || '_'] = i.message;
    throw new BadRequestException({ code: 'validation', fields });
  }
}
