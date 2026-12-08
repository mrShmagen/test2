import Foundation

struct Record: Identifiable {
    let raw: [String: Any]
    init(_ raw: [String: Any] = [:]) { self.raw = raw }
    var id: String { text("id", fallback: text("code", fallback: text("title", fallback: text("name")))) }
    func text(_ key: String, fallback: String = "") -> String {
        if let s = raw[key] as? String { return s }
        if let n = raw[key] as? NSNumber { return n.stringValue }
        return fallback
    }
    func number(_ key: String, fallback: Double = 0) -> Double { Double(text(key)) ?? fallback }
    func int(_ key: String, fallback: Int = 0) -> Int { Int(text(key)) ?? fallback }
    func bool(_ key: String) -> Bool { (raw[key] as? NSNumber)?.boolValue ?? ["1", "true"].contains(text(key)) }
    func object(_ key: String) -> Record? { (raw[key] as? [String: Any]).map(Record.init) }
    func rows(_ key: String) -> [Record] { (raw[key] as? [[String: Any]] ?? []).map(Record.init) }
    func has(_ key: String) -> Bool { raw[key] != nil && !(raw[key] is NSNull) }
    func replacing(_ key: String, _ value: Any) -> Record { var copy = raw; copy[key] = value; return Record(copy) }
}
struct APIError: LocalizedError {
    let message: String
    let status: Int
    var errorDescription: String? { message }
}
final class NoRedirect: NSObject, URLSessionTaskDelegate {
    func urlSession(_ session: URLSession, task: URLSessionTask, willPerformHTTPRedirection response: HTTPURLResponse, newRequest request: URLRequest, completionHandler: @escaping (URLRequest?) -> Void) { completionHandler(nil) }
}
final class API {
    static let base = URL(string: "https://app.pivland.ru/new4/")!
    private let delegate = NoRedirect()
    private lazy var session: URLSession = {
        let c = URLSessionConfiguration.ephemeral
        c.httpCookieAcceptPolicy = .onlyFromMainDocumentDomain
        c.httpShouldSetCookies = true
        c.requestCachePolicy = .reloadIgnoringLocalCacheData
        c.timeoutIntervalForRequest = 25
        c.timeoutIntervalForResource = 45
        return URLSession(configuration: c, delegate: delegate, delegateQueue: nil)
    }()
    static func image(_ path: String) -> URL? {
        guard !path.isEmpty, let u = URL(string: path, relativeTo: base)?.absoluteURL,
              u.scheme == "https", u.host == base.host, u.path.hasPrefix("/new4/images/") else { return nil }
        return u
    }
    func clear() {
        session.configuration.httpCookieStorage?.removeCookies(since: .distantPast)
        session.invalidateAndCancel()
        session = {
            let c = URLSessionConfiguration.ephemeral
            c.httpCookieAcceptPolicy = .onlyFromMainDocumentDomain
            c.requestCachePolicy = .reloadIgnoringLocalCacheData
            return URLSession(configuration: c, delegate: delegate, delegateQueue: nil)
        }()
    }
    func get(_ path: String) async throws -> Record { try await request(path, body: nil, type: nil) }
    func json(_ path: String, _ values: [String: String]) async throws -> Record {
        try await request(path, body: JSONSerialization.data(withJSONObject: values), type: "application/json")
    }
    func form(_ path: String, _ values: [String: String]) async throws -> Record {
        let allowed = CharacterSet.alphanumerics.union(CharacterSet(charactersIn: "-._~"))
        func enc(_ s: String) -> String { s.addingPercentEncoding(withAllowedCharacters: allowed) ?? "" }
        let body = values.sorted { $0.key < $1.key }.map { enc($0.key) + "=" + enc($0.value) }.joined(separator: "&")
        return try await request(path, body: Data(body.utf8), type: "application/x-www-form-urlencoded")
    }
    private func request(_ path: String, body: Data?, type: String?) async throws -> Record {
        guard let url = URL(string: path, relativeTo: Self.base)?.absoluteURL, url.scheme == "https",
              url.host == Self.base.host, url.path.hasPrefix("/new4/") else { throw APIError(message: "Некорректный адрес", status: 0) }
        var r = URLRequest(url: url)
        r.setValue("application/json", forHTTPHeaderField: "Accept")
        if let body { r.httpMethod = "POST"; r.httpBody = body; r.setValue(type, forHTTPHeaderField: "Content-Type") }
        let (bytes, response) = try await session.data(for: r)
        let status = (response as? HTTPURLResponse)?.statusCode ?? 0
        guard let object = (try? JSONSerialization.jsonObject(with: bytes)) as? [String: Any] else {
            throw APIError(message: "Сервис недоступен или API не установлен (\(status))", status: status)
        }
        let row = Record(object)
        guard (200..<300).contains(status), (!row.has("success") || row.bool("success")), (!row.has("ok") || row.bool("ok")) else {
            throw APIError(message: row.text("message", fallback: row.text("error", fallback: "Ошибка сервера (\(status))")), status: status)
        }
        return row
    }
}
