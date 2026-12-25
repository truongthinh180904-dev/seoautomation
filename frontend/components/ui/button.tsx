import * as React from "react"
import { Button as ButtonPrimitive } from "@base-ui/react/button"
import { cva, type VariantProps } from "class-variance-authority"

import { cn } from "@/lib/utils"

const buttonVariants = cva(
  "group/button inline-flex shrink-0 items-center justify-center rounded-[10px] border border-transparent bg-clip-padding text-[13px] font-medium whitespace-nowrap transition-all outline-none select-none cursor-pointer focus-visible:border-[#2583E9] focus-visible:ring-3 focus-visible:ring-[#2583E9]/20 active:not-aria-[haspopup]:translate-y-px disabled:pointer-events-none disabled:opacity-50 aria-invalid:border-[#E35D5B] aria-invalid:ring-3 aria-invalid:ring-[#E35D5B]/20 [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4",
  {
    variants: {
      variant: {
        default:
          "bg-[#2583E9] text-white shadow-[0_1px_2px_rgba(37,131,233,0.18)] hover:bg-[#1474D4] [a]:hover:bg-[#1474D4]",
        outline:
          "border-[#E8EDF3] bg-white text-[#172B4D] shadow-[0_1px_2px_rgba(16,24,40,0.03)] hover:bg-[#F8FAFC] hover:border-[#D5DFEC] hover:text-[#172B4D] aria-expanded:bg-[#F8FAFC]",
        secondary:
          "bg-[#EAF3FF] text-[#2583E9] hover:bg-[#DCEBFF] aria-expanded:bg-[#DCEBFF]",
        ghost:
          "text-[#667085] hover:bg-[#F1F5F9] hover:text-[#172B4D] aria-expanded:bg-[#F1F5F9]",
        destructive:
          "bg-[#E35D5B]/10 text-[#E35D5B] hover:bg-[#E35D5B]/20 focus-visible:border-[#E35D5B]/40 focus-visible:ring-[#E35D5B]/20",
        link: "text-[#2583E9] underline-offset-4 hover:underline",
      },
      size: {
        default:
          "h-9 gap-1.5 px-3.5 has-data-[icon=inline-end]:pr-3 has-data-[icon=inline-start]:pl-3",
        xs: "h-7 gap-1 rounded-[8px] px-2.5 text-xs in-data-[slot=button-group]:rounded-[10px] [&_svg:not([class*='size-'])]:size-3",
        sm: "h-8 gap-1.5 rounded-[9px] px-3 text-[13px] in-data-[slot=button-group]:rounded-[10px] [&_svg:not([class*='size-'])]:size-3.5",
        lg: "h-10 gap-2 rounded-[10px] px-4 text-sm has-data-[icon=inline-end]:pr-3.5 has-data-[icon=inline-start]:pl-3.5",
        icon: "size-9",
        "icon-xs":
          "size-7 rounded-[8px] in-data-[slot=button-group]:rounded-[10px] [&_svg:not([class*='size-'])]:size-3.5",
        "icon-sm":
          "size-8 rounded-[9px] in-data-[slot=button-group]:rounded-[10px]",
        "icon-lg": "size-10",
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
  variant = "default",
  size = "default",
  asChild,
  children,
  render,
  ...props
}: ButtonPrimitive.Props & VariantProps<typeof buttonVariants> & { asChild?: boolean }) {
  if (asChild && React.isValidElement(children)) {
    return (
      <ButtonPrimitive
        data-slot="button"
        nativeButton={false}
        className={cn(buttonVariants({ variant, size, className }))}
        render={children}
        {...props}
      />
    )
  }
  return (
    <ButtonPrimitive
      data-slot="button"
      className={cn(buttonVariants({ variant, size, className }))}
      render={render}
      {...props}
    >
      {children}
    </ButtonPrimitive>
  )
}

export { Button, buttonVariants }
