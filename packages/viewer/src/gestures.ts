/** What fingers, the mouse and the wheel can do. All places are those of the window. */
export interface Actions {
  /** "none" when the pages are scrolled by the browser. */
  mode(): 'pages' | 'zoomed' | 'none';
  /** Where the open pages are. */
  box(): DOMRect;
  /** A tap or click at this place. */
  turnAt(x: number): void;
  zoom(): number;
  /** Below 1 the zoom ends. */
  zoomTo(scale: number, x: number, y: number): void;
  move(x: number, y: number): void;
  hover(x: number, y: number): void;
  drag(fromX: number, fromY: number, x: number, y: number): void;
  release(fromX: number, x: number, quick: boolean): void;
}

const STILL = 8;
const TAP_TIME = 350;
const DOUBLE_TIME = 300;
const SWIPE_TIME = 300;
const SWIPE = 30;
const DOUBLE_ZOOM = 2.5;

interface Spot { x: number; y: number }

/** Listens until the returned function is called. */
export function gestures(root: HTMLElement, actions: Actions): () => void {
  const stop = new AbortController();
  const { signal } = stop;
  const fingers = new Map<number, Spot>();
  let down: (Spot & { time: number; moved: boolean; sideways: boolean; link: boolean }) | null = null;
  let pinch: { apart: number; zoom: number; x: number; y: number } | null = null;
  let last: (Spot & { time: number }) | null = null;
  let waiting: ReturnType<typeof setTimeout> | undefined;
  /** The mouse moved the page, so letting go over a link does not open it. */
  let dragged = false;
  signal.addEventListener('abort', () => clearTimeout(waiting));

  const two = (): { apart: number; x: number; y: number } => {
    const [a, b] = [...fingers.values()] as [Spot, Spot];
    return { apart: Math.hypot(a.x - b.x, a.y - b.y) || 1, x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 };
  };
  const within = ({ left, right, top, bottom }: DOMRect, { x, y }: Spot): boolean => x >= left && x <= right && y >= top && y <= bottom;

  const tap = (spot: Spot, time: number): void => {
    clearTimeout(waiting);
    if (last && time - last.time < DOUBLE_TIME && Math.hypot(spot.x - last.x, spot.y - last.y) < 30) {
      last = null;
      actions.zoomTo(actions.zoom() > 1.05 ? 0 : DOUBLE_ZOOM, spot.x, spot.y);
      return;
    }
    last = { ...spot, time };
    // Only once it is clear that no second tap follows.
    if (actions.mode() === 'pages') waiting = setTimeout(() => actions.turnAt(spot.x), DOUBLE_TIME);
  };

  root.addEventListener('pointerdown', (event) => {
    if ((event.pointerType === 'mouse' && event.button !== 0) || (event.target as Element).closest('input')) return;
    dragged = false;
    const link = (event.target as Element).closest('a, button') !== null;
    if (actions.mode() === 'none' && event.pointerType === 'mouse') return;
    const spot = { x: event.clientX, y: event.clientY };
    fingers.set(event.pointerId, spot);
    if (fingers.size === 1) {
      if (actions.mode() === 'pages' && !within(actions.box(), spot)) return;
      down = { ...spot, time: event.timeStamp, moved: false, sideways: false, link };
      // The click would no longer reach a link.
      if (!link && actions.mode() !== 'none' && event.pointerType === 'mouse') root.setPointerCapture(event.pointerId);
    } else if (fingers.size === 2) {
      clearTimeout(waiting);
      if (down?.sideways) actions.release(down.x, down.x, false);
      down = null;
      const { apart, x, y } = two();
      pinch = { apart, zoom: actions.zoom(), x, y };
    }
  }, { signal });

  root.addEventListener('pointermove', (event) => {
    const finger = fingers.get(event.pointerId);
    const spot = { x: event.clientX, y: event.clientY };
    if (!finger) {
      if (event.pointerType === 'mouse' && actions.mode() === 'pages') actions.hover(spot.x, spot.y);
      return;
    }
    const by = { x: spot.x - finger.x, y: spot.y - finger.y };
    fingers.set(event.pointerId, spot);
    if (pinch && fingers.size === 2) {
      const now = two();
      // Two fingers also move the page.
      if (actions.mode() === 'zoomed') actions.move(now.x - pinch.x, now.y - pinch.y);
      pinch.x = now.x;
      pinch.y = now.y;
      const scale = pinch.zoom * now.apart / pinch.apart;
      if (actions.mode() !== 'pages' || scale > 1.02) actions.zoomTo(Math.max(1, scale), now.x, now.y);
      return;
    }
    if (down) {
      const far = { x: spot.x - down.x, y: spot.y - down.y };
      if (!down.moved && Math.hypot(far.x, far.y) > STILL) {
        down.moved = true;
        down.sideways = Math.abs(far.x) > Math.abs(far.y);
        if (down.link && actions.mode() !== 'none') {
          // Fingers that moved make no click.
          dragged = event.pointerType === 'mouse';
          if (dragged) root.setPointerCapture(event.pointerId);
        }
      }
    }
    if (actions.mode() === 'zoomed') actions.move(by.x, by.y);
    else if (down?.sideways && actions.mode() === 'pages') actions.drag(down.x, down.y, spot.x, spot.y);
  }, { signal });

  const lift = (event: PointerEvent): void => {
    if (!fingers.delete(event.pointerId)) return;
    if (pinch) {
      if (fingers.size < 2) {
        pinch = null;
        if (actions.zoom() < 1.05) actions.zoomTo(0, event.clientX, event.clientY);
      }
      return;
    }
    // The click, if there is one, comes right after this.
    if (dragged) setTimeout(() => { dragged = false; });
    const began = down;
    down = null;
    if (!began) return;
    const cancelled = event.type === 'pointercancel';
    const time = event.timeStamp - began.time;
    if (began.sideways && actions.mode() === 'pages') {
      const x = cancelled ? began.x : event.clientX;
      actions.release(began.x, x, time < SWIPE_TIME && Math.abs(x - began.x) > SWIPE);
    } else if (!began.moved && !began.link && !cancelled && time < TAP_TIME) {
      tap({ x: event.clientX, y: event.clientY }, event.timeStamp);
    }
  };
  root.addEventListener('pointerup', lift, { signal });
  root.addEventListener('pointercancel', lift, { signal });
  root.addEventListener('click', (event) => {
    if (!dragged) return;
    dragged = false;
    event.preventDefault();
    event.stopPropagation();
  }, { signal, capture: true });

  root.addEventListener('dblclick', (event) => {
    if ((event.target as Element).closest('a, button')) return;
    if (actions.mode() === 'none' && matchMedia('(pointer: fine)').matches) {
      actions.zoomTo(actions.zoom() > 1.05 ? 0 : DOUBLE_ZOOM, event.clientX, event.clientY);
    }
  }, { signal });

  root.addEventListener('wheel', (event) => {
    const unit = event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? root.clientHeight : 1;
    if (event.ctrlKey) {
      // Browsers report a pinch on a touchpad in the same way.
      event.preventDefault();
      const factor = Math.exp(-Math.max(-50, Math.min(50, event.deltaY * unit)) * 0.01);
      if (factor > 1 || actions.zoom() > 1) actions.zoomTo(actions.zoom() * factor < 1.02 ? 0 : actions.zoom() * factor, event.clientX, event.clientY);
    } else if (actions.mode() === 'zoomed') {
      event.preventDefault();
      actions.move(-event.deltaX * unit, -event.deltaY * unit);
    }
  }, { signal, passive: false });

  // The browser would scroll or zoom the whole site with two fingers.
  for (const type of ['touchstart', 'touchmove'] as const) {
    root.addEventListener(type, (event) => {
      if (event.cancelable && (event.touches.length > 1 || (type === 'touchmove' && actions.mode() === 'zoomed'))) event.preventDefault();
    }, { signal, passive: false });
  }

  return () => stop.abort();
}
