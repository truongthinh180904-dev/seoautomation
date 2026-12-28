import * as React from "react"

import { cn } from "@/lib/utils"

function Textarea({ className, ...props }: React.ComponentProps<"textarea">) {
  return (
    <textarea
      data-slot="textarea"
      className={cn(
        "flex field-sizing-content min-h-20 w-full rounded-[9px] border border-[#E8EDF3] bg-white px-3 py-2 text-sm text-[#172B4D] transition-colors outline-none placeholder:text-[#98A2B3] hover:border-[#D0D9E4] focus-visible:border-[#2583E9] focus-visible:ring-3 focus-visible:ring-[#2583E9]/15 disabled:cursor-not-allowed disabled:bg-[#F8FAFC] disabled:text-[#98A2B3] aria-invalid:border-[#E35D5B] aria-invalid:ring-3 aria-invalid:ring-[#E35D5B]/15",
        className
      )}
      {...props}
    />
  )
}

export { Textarea }
