import { mergeProps } from "@base-ui/react/merge-props"
import { useRender } from "@base-ui/react/use-render"
import { cva, type VariantProps } from "class-variance-authority"

import { cn } from "@/lib/utils"

const badgeVariants = cva(
  "group/badge inline-flex h-5.5 w-fit shrink-0 items-center justify-center gap-1 overflow-hidden rounded-full border border-transparent px-2.5 py-0.5 text-[11px] font-medium whitespace-nowrap transition-all focus-visible:border-[#2583E9] focus-visible:ring-[3px] focus-visible:ring-[#2583E9]/20 has-data-[icon=inline-end]:pr-1.5 has-data-[icon=inline-start]:pl-1.5 aria-invalid:border-[#E35D5B] aria-invalid:ring-[#E35D5B]/20 [&>svg]:pointer-events-none [&>svg]:size-3!",
  {
    variants: {
      variant: {
        default: "bg-[#2583E9] text-white [a]:hover:bg-[#1474D4]",
        secondary:
          "bg-[#EAF3FF] text-[#2583E9] [a]:hover:bg-[#DCEBFF]",
        destructive:
          "bg-[#FEF2F2] text-[#E35D5B] border-[#FECACA]/60 [a]:hover:bg-[#FEE2E2]",
        outline:
          "border-[#E8EDF3] bg-white text-[#667085] [a]:hover:bg-[#F8FAFC] [a]:hover:text-[#172B4D]",
        ghost:
          "text-[#667085] hover:bg-[#F1F5F9] hover:text-[#172B4D]",
        link: "text-[#2583E9] underline-offset-4 hover:underline",
      },
    },
    defaultVariants: {
      variant: "default",
    },
  }
)

function Badge({
  className,
  variant = "default",
  render,
  ...props
}: useRender.ComponentProps<"span"> & VariantProps<typeof badgeVariants>) {
  return useRender({
    defaultTagName: "span",
    props: mergeProps<"span">(
      {
        className: cn(badgeVariants({ variant }), className),
      },
      props
    ),
    render,
    state: {
      slot: "badge",
      variant,
    },
  })
}

export { Badge, badgeVariants }
