import AppKit
for s in [192, 512, 180] {
  let size = CGFloat(s)
  let img = NSImage(size: NSSize(width: size, height: size))
  img.lockFocus()
  NSColor(red: 0.184, green: 0.357, blue: 0.827, alpha: 1).setFill()
  NSBezierPath(rect: NSRect(x: 0, y: 0, width: size, height: size)).fill()
  let p = NSMutableParagraphStyle(); p.alignment = .center
  let a1: [NSAttributedString.Key: Any] = [.font: NSFont.systemFont(ofSize: size * 0.30, weight: .heavy), .foregroundColor: NSColor.white, .paragraphStyle: p]
  let a2: [NSAttributedString.Key: Any] = [.font: NSFont.systemFont(ofSize: size * 0.17, weight: .bold), .foregroundColor: NSColor(red: 1, green: 0.85, blue: 0.3, alpha: 1), .paragraphStyle: p]
  ("НВО" as NSString).draw(in: NSRect(x: 0, y: size * 0.42, width: size, height: size * 0.36), withAttributes: a1)
  ("⭐ 7 клас" as NSString).draw(in: NSRect(x: 0, y: size * 0.20, width: size, height: size * 0.22), withAttributes: a2)
  img.unlockFocus()
  let rep = NSBitmapImageRep(data: img.tiffRepresentation!)!
  let name = s == 180 ? "apple-touch-icon" : "icon-\(s)"
  try! rep.representation(using: .png, properties: [:])!.write(to: URL(fileURLWithPath: "nvo/\(name).png"))
}
