import SwiftUI

@main
struct PivlandApp: App {
    @StateObject private var model = StoreModel()
    var body: some Scene {
        WindowGroup { RootView().environmentObject(model).tint(BrandPalette.amber) }
    }
}
