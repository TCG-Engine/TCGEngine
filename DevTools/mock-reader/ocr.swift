// Offline text recognition for the mock-card reader (macOS only: Apple's Vision framework, no installs, no network).
//   swift ocr.swift <image> [--crop x,y,w,h] [--scale N]
// Prints one JSON object: {"width":W,"height":H,"lines":[{"text","conf","x","y","w","h"}]} — boxes are fractions of the ORIGINAL image,
// origin top-left. --crop is given in fractions of the original (x,y,w,h); --scale upscales the cropped region before reading (small
// stat circles and the SKY cost badge are missed by a full-image pass but read well at 4×).
import Foundation
import Vision
import AppKit

func fail(_ msg: String) -> Never { print("{\"error\":\"\(msg)\"}"); exit(1) }

var args = Array(CommandLine.arguments.dropFirst())
guard let path = args.first else { fail("usage: ocr.swift <image> [--crop x,y,w,h] [--scale N]") }
var crop: [Double]? = nil
var scale: Double = 1
var i = 1
while i < args.count {
    if args[i] == "--crop", i + 1 < args.count { crop = args[i + 1].split(separator: ",").compactMap { Double($0) }; i += 2 }
    else if args[i] == "--scale", i + 1 < args.count { scale = Double(args[i + 1]) ?? 1; i += 2 }
    else { i += 1 }
}
guard let img = NSImage(contentsOfFile: path), var cg = img.cgImage(forProposedRect: nil, context: nil, hints: nil) else { fail("cannot read image") }
let W = Double(cg.width), H = Double(cg.height)
var cx = 0.0, cy = 0.0, cw = 1.0, ch = 1.0   // the read region, as fractions of the original
if let c = crop, c.count == 4 {
    cx = max(0, c[0]); cy = max(0, c[1]); cw = min(1 - cx, c[2]); ch = min(1 - cy, c[3])
    let rect = CGRect(x: cx * W, y: cy * H, width: cw * W, height: ch * H).integral
    guard let cropped = cg.cropping(to: rect) else { fail("bad crop") }
    cg = cropped
}
if scale > 1 {
    let w = Int(Double(cg.width) * scale), h = Int(Double(cg.height) * scale)
    guard let ctx = CGContext(data: nil, width: w, height: h, bitsPerComponent: 8, bytesPerRow: 0,
                              space: CGColorSpaceCreateDeviceRGB(), bitmapInfo: CGImageAlphaInfo.premultipliedLast.rawValue) else { fail("cannot scale") }
    ctx.interpolationQuality = .high
    ctx.setFillColor(CGColor(red: 0, green: 0, blue: 0, alpha: 1)); ctx.fill(CGRect(x: 0, y: 0, width: w, height: h))
    ctx.draw(cg, in: CGRect(x: 0, y: 0, width: w, height: h))
    if let up = ctx.makeImage() { cg = up }
}
let req = VNRecognizeTextRequest()
req.recognitionLevel = .accurate
req.usesLanguageCorrection = false      // card text is names and game terms: "correcting" it only hurts
req.recognitionLanguages = ["en-US"]
if scale > 1 { req.minimumTextHeight = 0.0 }
do { try VNImageRequestHandler(cgImage: cg, options: [:]).perform([req]) } catch { fail("vision failed: \(error)") }
var lines: [[String: Any]] = []
for o in (req.results ?? []) {
    guard let c = o.topCandidates(1).first else { continue }
    let b = o.boundingBox   // normalised to the READ region, origin bottom-left
    lines.append(["text": c.string, "conf": c.confidence,
                  "x": cx + b.minX * cw, "y": cy + (1 - b.maxY) * ch, "w": b.width * cw, "h": b.height * ch])
}
let data = try JSONSerialization.data(withJSONObject: ["width": Int(W), "height": Int(H), "lines": lines], options: [.sortedKeys])
print(String(data: data, encoding: .utf8)!)
