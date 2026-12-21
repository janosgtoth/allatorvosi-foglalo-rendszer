import { Loader2Icon } from "lucide-react"

import { cn } from "@/lib/utils"

/**
 * Forgó jel. Önállóan állapotjelző („Folyamatban”); gombon belül `decorative`, hogy ne
 * kerüljön a gomb hozzáférhető nevébe. Csökkentett mozgásnál áll.
 */
function Spinner({
  className,
  decorative = false,
  ...props
}: React.ComponentProps<"svg"> & { decorative?: boolean }) {
  return (
    <Loader2Icon
      {...(decorative
        ? { "aria-hidden": true }
        : { role: "status", "aria-label": "Folyamatban" })}
      className={cn("size-4 animate-spin motion-reduce:animate-none", className)}
      {...props}
    />
  )
}

export { Spinner }
