import { z } from 'zod'

export const taskInput = z.object({
  title: z.string().refine(value => value.isWellFormed() && !value.includes('\0'), 'Enter valid UTF-8 text.')
    .transform(value => value.replace(/^\p{White_Space}+|\p{White_Space}+$/gu, ''))
    .refine(value => Array.from(value).length >= 1, 'Enter a title.')
    .refine(value => Array.from(value).length <= 120, 'Use at most 120 characters.')
})
