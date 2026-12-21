import { Slot } from "@radix-ui/react-slot"
import { cva, type VariantProps } from "class-variance-authority"
import * as React from "react"

import { cn } from "@/lib/utils"

// Helyi módosítás: minden méret legalább 48 px magas (érintési cél), a fókusz 3 px-es tintakeret.
// Tailwind v4-ben az `outline-none` a keret stílusát is kioltja, ezért kell a `focus-visible:outline-solid`.
const buttonVariants = cva(
  "inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg font-semibold transition-colors disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg:not([class*='size-'])]:size-5 [&_svg]:shrink-0 outline-none focus-visible:outline-3 focus-visible:outline-solid focus-visible:outline-offset-2 focus-visible:outline-ink aria-invalid:border-destructive",
  {
    variants: {
      variant: {
        // Mélytürkiz kitöltés, fehér szöveg (4,86:1).
        default: "bg-primary text-primary-foreground hover:bg-teal-ink",
        // Romboló művelet: sötétebb sürgős-piros, fehér szöveg (5,88:1).
        destructive: "bg-destructive text-white hover:bg-destructive/90",
        // 2 px tintakeret fehér lapon.
        outline: "border-2 border-ink bg-background text-ink hover:bg-ground",
        secondary: "bg-secondary text-secondary-foreground hover:bg-line",
        ghost: "text-ink hover:bg-ground",
        link: "text-teal-ink underline underline-offset-4 hover:no-underline",
        // Nagy tintagomb (türkiz mezőn is AA: 6,79:1).
        ink: "bg-ink text-white hover:bg-ink/85",
        // A mélytürkiz személyzeti sávon (fehér szöveg és keret, 4,86:1).
        onBar: "border-2 border-white/70 bg-transparent text-white hover:border-white hover:bg-white/10",
      },
      size: {
        default: "h-12 px-5 text-base has-[>svg]:px-4",
        sm: "h-12 px-3.5 text-sm has-[>svg]:px-3",
        lg: "h-14 px-6 text-lg has-[>svg]:px-5",
        xl: "min-h-20 whitespace-normal px-8 py-4 text-2xl leading-tight [&_svg:not([class*='size-'])]:size-7",
        icon: "size-12",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  }
)

function Button({
  className,
  variant,
  size,
  asChild = false,
  ...props
}: React.ComponentProps<"button"> &
  VariantProps<typeof buttonVariants> & {
    asChild?: boolean
  }) {
  const Comp = asChild ? Slot : "button"

  return (
    <Comp
      data-slot="button"
      className={cn(buttonVariants({ variant, size, className }))}
      {...props}
    />
  )
}

export { Button, buttonVariants }
