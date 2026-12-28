import * as React from "react"
import { Input as InputPrimitive } from "@base-ui/react/input"

import { cn } from "@/lib/utils"

function Input({ className, type, ...props }: React.ComponentProps<"input">) {
  return (
    <InputPrimitive
      type={type}
      data-slot="input"
      className={cn(
        "h-9 w-full min-w-0 rounded-[9px] border border-[#E8EDF3] bg-white px-3 py-1.5 text-sm text-[#172B4D] transition-colors outline-none file:inline-flex file:h-6 file:border-0 file:bg-transparent file:text-sm file:font-medium file:text-[#172B4D] placeholder:text-[#98A2B3] hover:border-[#D0D9E4] focus-visible:border-[#2583E9] focus-visible:ring-3 focus-visible:ring-[#2583E9]/15 disabled:pointer-events-none disabled:cursor-not-allowed disabled:bg-[#F8FAFC] disabled:text-[#98A2B3] aria-invalid:border-[#E35D5B] aria-invalid:ring-3 aria-invalid:ring-[#E35D5B]/15",
        className
      )}
      {...props}
    />
  )
}

export { Input }
