import * as React from "react"

import { cn } from "@/lib/utils"

type TabsContextValue = { value: string; onValueChange: (value: string) => void; baseId: string }

const TabsContext = React.createContext<TabsContextValue | null>(null)

function useTabs(): TabsContextValue {
  const context = React.useContext(TabsContext)
  if (!context) {
    throw new Error("Tabs components must be used inside <Tabs>.")
  }

  return context
}

/** Controlled tabs in the shape of the shadcn/Radix API; the value is owned by the caller (here: the URL). */
function Tabs({
  value,
  onValueChange,
  className,
  ...props
}: Omit<React.ComponentProps<"div">, "onChange"> & {
  value: string
  onValueChange: (value: string) => void
}) {
  const baseId = React.useId()

  return (
    <TabsContext.Provider value={{ value, onValueChange, baseId }}>
      <div data-slot="tabs" className={cn("flex flex-col gap-4", className)} {...props} />
    </TabsContext.Provider>
  )
}

function TabsList({ className, onKeyDown, ...props }: React.ComponentProps<"div">) {
  const handleKeyDown = (event: React.KeyboardEvent<HTMLDivElement>) => {
    onKeyDown?.(event)
    if (event.defaultPrevented) {
      return
    }
    const keys = ["ArrowLeft", "ArrowRight", "Home", "End"]
    if (!keys.includes(event.key)) {
      return
    }
    const triggers = Array.from(
      event.currentTarget.querySelectorAll<HTMLButtonElement>('[role="tab"]:not(:disabled)')
    )
    const current = triggers.indexOf(document.activeElement as HTMLButtonElement)
    if (triggers.length === 0 || current === -1) {
      return
    }
    event.preventDefault()
    const next =
      event.key === "Home"
        ? 0
        : event.key === "End"
          ? triggers.length - 1
          : (current + (event.key === "ArrowRight" ? 1 : -1) + triggers.length) % triggers.length
    triggers[next].focus()
    triggers[next].click()
  }

  return (
    <div
      data-slot="tabs-list"
      role="tablist"
      className={cn("flex w-full items-center gap-1 overflow-x-auto border-b border-border", className)}
      onKeyDown={handleKeyDown}
      {...props}
    />
  )
}

function TabsTrigger({
  value,
  className,
  onClick,
  ...props
}: Omit<React.ComponentProps<"button">, "value"> & { value: string }) {
  const tabs = useTabs()
  const selected = tabs.value === value

  return (
    <button
      type="button"
      role="tab"
      id={`${tabs.baseId}-tab-${value}`}
      aria-selected={selected}
      aria-controls={`${tabs.baseId}-panel-${value}`}
      tabIndex={selected ? 0 : -1}
      data-slot="tabs-trigger"
      data-state={selected ? "active" : "inactive"}
      className={cn(
        "text-muted-foreground hover:text-foreground focus-visible:ring-ring/50 -mb-px inline-flex min-h-11 shrink-0 items-center justify-center border-b-2 border-transparent px-3 py-2 text-sm font-medium whitespace-nowrap transition-colors outline-none focus-visible:ring-[3px] disabled:pointer-events-none disabled:opacity-50 md:min-h-10",
        "data-[state=active]:border-primary data-[state=active]:text-foreground",
        className
      )}
      onClick={(event) => {
        onClick?.(event)
        if (!event.defaultPrevented) {
          tabs.onValueChange(value)
        }
      }}
      {...props}
    />
  )
}

function TabsContent({
  value,
  className,
  ...props
}: Omit<React.ComponentProps<"div">, "value"> & { value: string }) {
  const tabs = useTabs()
  if (tabs.value !== value) {
    return null
  }

  return (
    <div
      data-slot="tabs-content"
      role="tabpanel"
      id={`${tabs.baseId}-panel-${value}`}
      aria-labelledby={`${tabs.baseId}-tab-${value}`}
      tabIndex={0}
      className={cn("outline-none focus-visible:ring-ring/50 focus-visible:ring-[3px] rounded-md", className)}
      {...props}
    />
  )
}

export { Tabs, TabsContent, TabsList, TabsTrigger }
